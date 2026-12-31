<?php

namespace App\Modules\Core\Work\Imports\Services;

use App\Platform\Forms\FormContext;
use App\Platform\Support\ApplicationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Imports a kept file into a module, row by row, through the module's own create and edit services. A row finds an
 * existing record by the first match field it fills; then, as the user chose, it is skipped or updated (only the
 * cells it fills: a blank cell never clears a value). A wrong row makes nothing go in ("import nothing", one
 * transaction) or is passed over ("skip it", each row on its own). A dry run (the Check step) always rolls back.
 *
 * The plan: mapping (header => field key or null), values (field => lowercased cell => id or value), context (a
 * scoped list's fixed fields, as a form opened with settings fixes them), exists (skip|update), wrong (nothing|skip).
 */
final class ModuleImporter
{
    /** The rows that did not go in that a result keeps (with their cells and why); the counts are kept in full. */
    public const ROWS_KEPT = 500;

    /**
     * A dry run also names the rows that would go in (`went_in`: row, kind, label), for a request to list.
     *
     * @return array{new: int, updated: int, skipped: int, wrong: int, rows: list<array{row: int, kind: string, why: string, cells: array<string, string>}>, rows_count: int, all_rows: list<array{row: int, kind: string, why: string, cells: array<string, string>}>, refused: ?string}
     */
    public function run(ModuleImport $import, ImportFile $file, array $plan, bool $dryRun): array
    {
        $mapping = array_filter((array) ($plan['mapping'] ?? []), fn ($f) => is_string($f) && $f !== '' && $import->field($f) !== null);
        $exists = ($plan['exists'] ?? 'skip') === 'update' ? 'update' : 'skip';
        $allOrNothing = ($plan['wrong'] ?? 'nothing') !== 'skip';
        $result = ['new' => 0, 'updated' => 0, 'skipped' => 0, 'wrong' => 0, 'all_rows' => [], 'refused' => null];

        $fixed = FormContext::for($import->module)->resolve((array) ($plan['context'] ?? []));
        if ($fixed['refused'] !== null) {
            return ['refused' => $fixed['refused']['message']] + $result + ['rows' => [], 'rows_count' => 0];
        }
        $fixedValues = array_map(fn ($f) => $f['value'], $fixed['fixed']);
        $mapping = array_filter($mapping, fn ($f) => ! array_key_exists($f, $fixedValues)); // a fixed field's column is not read
        $missing = array_values(array_filter($import->fields, fn ($f) => $f['required'] && ! in_array($f['key'], $mapping, true) && ! array_key_exists($f['key'], $fixedValues)));
        if ($missing !== []) {
            return ['refused' => __('imports.unmapped', ['fields' => implode(', ', array_map(fn ($f) => ModuleImport::label($f), $missing))])] + $result + ['rows' => [], 'rows_count' => 0];
        }
        $resolver = new ImportResolver($import, (array) ($plan['values'] ?? []));

        // a row is called by its first filled field, in the order the module declares them
        $names = array_values(array_filter(array_map(fn ($f) => array_search($f['key'], $mapping, true), $import->fields), 'is_string'));
        $work = function () use ($import, $file, $mapping, $fixedValues, $exists, $resolver, $names, $dryRun, &$result) {
            foreach ($file->rows as $i => $_) {
                $cells = $file->row($i);
                $rowNumber = $i + 2; // the header is row 1
                $outcome = $this->row($import, $cells, $mapping, $fixedValues, $exists, $resolver);
                $result[$outcome['kind']]++;
                if ($dryRun && in_array($outcome['kind'], ['new', 'updated'], true)) {
                    $result['went_in'][] = ['row' => $rowNumber, 'kind' => $outcome['kind'], 'label' => (string) (collect($names)->map(fn ($h) => trim((string) ($cells[$h] ?? '')))->first(fn ($v) => $v !== '') ?? '')];
                }
                if (in_array($outcome['kind'], ['skipped', 'wrong'], true)) {
                    $result['all_rows'][] = ['row' => $rowNumber, 'kind' => $outcome['kind'], 'why' => $outcome['why'], 'cells' => $cells];
                }
            }
        };

        DB::beginTransaction();
        try {
            $work();
            $keep = ! $dryRun && ! ($allOrNothing && $result['wrong'] > 0);
            $keep ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }
        if (! $dryRun && $allOrNothing && $result['wrong'] > 0) { // nothing went in: say so in the counts
            $result['nothing'] = true;
        }
        $result['rows'] = array_slice($result['all_rows'], 0, self::ROWS_KEPT);
        $result['rows_count'] = count($result['all_rows']);

        return $result;
    }

    /** @return array{kind: 'new'|'updated'|'skipped'|'wrong', why: string} */
    private function row(ModuleImport $import, array $cells, array $mapping, array $fixedValues, string $exists, ImportResolver $resolver): array
    {
        $data = [];
        foreach ($mapping as $header => $key) {
            $cell = trim((string) ($cells[$header] ?? ''));
            if ($cell === '') {
                continue; // a blank cell never sets, nor clears, a value
            }
            $field = $import->field($key);
            if ($resolver->resolves($field)) {
                $r = $resolver->resolve($field, $cell);
                if ($r['state'] !== 'ok') {
                    return ['kind' => 'wrong', 'why' => $this->unresolved($field, $cell, $r, $resolver)];
                }
                $data[$key] = $r['value'];
            } else {
                $data[$key] = $cell;
            }
        }
        $data = $fixedValues + $data;

        $existing = null;
        $stronger = []; // the match fields before this one that the row fills, and that found nothing
        foreach ($import->match as $m) {
            if (isset($data[$m]) && $data[$m] !== '') {
                $value = $import->asStored($m, $data[$m]);
                $found = $import->query()->when(is_string($value), // a name or an email, as typed: case ignored
                    fn ($q) => $q->whereRaw('LOWER('.$q->getModel()->qualifyColumn($m).') = ?', [mb_strtolower($value)]),
                    fn ($q) => $q->where($q->getModel()->qualifyColumn($m), $value))->limit(2)->get();
                if ($found->count() > 1) {
                    return ['kind' => 'wrong', 'why' => __('imports.matchesTwo', ['field' => ModuleImport::label($import->field($m)), 'value' => (string) $data[$m]])];
                }
                $existing = $found->first();
                foreach ($existing === null ? [] : $stronger as $s => $given) {
                    $kept = (string) $existing->getAttribute($s);
                    if ($kept !== '' && mb_strtolower($kept) !== mb_strtolower((string) $given)) {
                        $existing = null; // the same name with another phone is someone else: never written over
                        break;
                    }
                }
                if ($existing !== null) {
                    break;
                }
                $stronger[$m] = $value;
            }
        }
        if ($existing !== null && $exists === 'skip') {
            return ['kind' => 'skipped', 'why' => __('imports.exists', ['field' => ModuleImport::label($import->field($m))])];
        }

        DB::beginTransaction(); // a savepoint: a wrong row leaves nothing behind
        try {
            $response = $existing !== null
                ? app($import->editService())->execute($data, ['uuid' => $existing->getAttribute('uuid')])
                : app($import->createService())->execute($data);
            if (! ($response['status'] ?? false)) {
                DB::rollBack();

                return ['kind' => 'wrong', 'why' => $this->messageOf($response)];
            }
            DB::commit();

            return ['kind' => $existing !== null ? 'updated' : 'new', 'why' => ''];
        } catch (ValidationException $e) {
            DB::rollBack();

            return ['kind' => 'wrong', 'why' => implode(' ', collect($e->errors())->flatten()->all())];
        } catch (ApplicationException $e) {
            DB::rollBack();

            return ['kind' => 'wrong', 'why' => $e->getMessage()];
        }
    }

    private function unresolved(array $field, string $cell, array $r, ImportResolver $resolver): string
    {
        $label = ModuleImport::label($field);
        if ($r['state'] === 'ambiguous') {
            return __('imports.ambiguous', ['field' => $label, 'value' => $cell, 'names' => implode(', ', array_column($r['candidates'], 'label'))]);
        }
        $names = array_column($field['refers'] !== null ? $resolver->records($field, 9) : $resolver->options($field), 'label');
        $list = implode(', ', array_slice($names, 0, 8)).(count($names) > 8 ? ', …' : '');

        return $names === []
            ? __('imports.unknownNone', ['field' => $label, 'value' => $cell])
            : __('imports.unknown', ['field' => $label, 'value' => $cell, 'names' => $list]);
    }

    private function messageOf(array $response): string
    {
        $errors = collect((array) ($response['errors'] ?? $response['data']['errors'] ?? []))->flatten()->filter(fn ($m) => is_string($m))->all();

        return $errors !== [] ? implode(' ', $errors) : (string) ($response['message'] ?? __('imports.failedRow'));
    }
}
