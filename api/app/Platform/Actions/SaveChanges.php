<?php

namespace App\Platform\Actions;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\System\WorkflowStatuses\WorkflowStatuses;
use App\Platform\Modules\FieldLabels;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Support\DocumentLines\LineMaths;
use App\Platform\Support\Export\ExportText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * What a save would do, as rows a user reads: the field by its name on the form, its value now and the new one. A related
 * record shows its name and a status its label, never a number; a document shows each line that changes, and its total.
 *
 * The names are the web's own words (FieldLabels): module.json `"fields": { "due_date": "tasks.form.due" }` (or
 * `{ "label": …, "module": "Roles" }` for a value that is another module's uuid), else the label its import block gives the
 * field, else the column in words ("Due date"). A row keeps the key, so each reader sees it in their language.
 */
final class SaveChanges
{
    private const TEXT = 500;

    /**
     * @param  Model  $record  the record as it is, or an unsaved one for a create
     * @param  array<string, mixed>  $input  the validated values
     * @param  array<string, mixed>  $rules  the rules they passed, where the service has them (a table a value must exist in)
     * @return list<array{label: string, field: string, kind: string, was: mixed, now: mixed}>
     */
    public static function of(string $module, Model $record, array $input, array $rules = []): array
    {
        // its lines are read by the columns the model names; lines kept another way are a field like any other
        $document = defined($record::class.'::LINES') && isset($record::LINES['columns']) && is_array($input['lines'] ?? null);
        $rows = $unsure = [];
        foreach ($document ? array_diff_key($input, ['lines' => 1] + (self::priced($record) ? ['total' => 1] : [])) : $input as $field => $now) {
            $same = $record->exists ? self::same($record, (string) $field, $now) : in_array($now, [null, '', []], true);
            if ($same === true) {
                continue;
            }
            $row = self::row($module, $record, (string) $field, $now, $rules);
            $same === null ? $unsure[] = $row : $rows[] = $row;
        }
        $rows = $document ? [...$rows, ...self::lines($record, $input, $rules)] : $rows;

        return [...$rows, ...$unsure]; // what cannot be compared is shown, never left out of what is approved
    }

    /** Whether a document's total can be worked out from its lines: they have a quantity and a price by those names. */
    private static function priced(Model $record): bool
    {
        return ($record::LINES['kind'] ?? 'sale') === 'stock' || array_diff(['qty', 'price'], $record::LINES['columns']) === [];
    }

    /** One field's change, its value now and the new one. */
    private static function row(string $module, Model $record, string $field, mixed $now, array $rules): array
    {
        $was = $record->exists ? self::current($record, $field) : null;
        $date = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1;
        $kind = match (true) {
            is_bool($now) || self::isBoolean($record, $field) => 'bool',
            ($date($now) || $now === null) && ($date($was) || $was === null) && ($now ?? $was) !== null => 'date',
            default => 'text',
        };
        if (is_array($now) || is_array($was)) {
            [$was, $now] = self::lists((array) $was, (array) $now, $record->exists);
        } elseif ($kind === 'text') {
            [$was, $now] = [self::name($module, $record, $field, $was, $rules), self::name($module, $record, $field, $now, $rules)];
        }

        return ['label' => self::label($module, $field), 'field' => $field, 'kind' => $kind, 'was' => $was, 'now' => $now];
    }

    /**
     * The rows as a reader sees them: names and dates in their language.
     *
     * @return list<array{label: string, was: ?string, now: ?string}>
     */
    public static function present(array $rows): array
    {
        $text = ExportText::current();
        $say = fn (string $kind, mixed $v) => match (true) {
            $v === null || $v === '' => null,
            $kind === 'bool' => $text->t($v ? 'forms.changes.yes' : 'forms.changes.no'),
            $kind === 'line' => implode(', ', array_map(fn ($column, $value) => str_ends_with($column, '_id') ? $value : self::column($text, $column).' '.$value, array_keys($v), $v)),
            $kind === 'date' => $text->day((string) $v) ?: (string) $v,
            default => ExportText::str($v),
        };

        return array_map(function (array $row) use ($text, $say) {
            $label = $text->t($row['label'], ['n' => $row['n'] ?? '']);

            return [
                'label' => $label === $row['label'] && str_contains($label, '.') ? self::inWords($row['field']) : $label,
                'was' => $say($row['kind'], $row['was']),
                'now' => $say($row['kind'], $row['now']),
            ];
        }, $rows);
    }

    /** The value a field has now, as the form sends it. */
    public static function current(Model $record, string $field): mixed
    {
        if (array_key_exists("{$field}_media_id", $record->getAttributes())) { // a file travels as its uuid
            return MediaModel::query()->whereKey($record->getAttribute("{$field}_media_id"))->value('uuid');
        }
        $value = $record->getAttribute($field);

        return $value instanceof \DateTimeInterface ? preg_replace('/ 00:00:00(\.0+)?$/', '', (string) $record->getRawOriginal($field)) : $value;
    }

    /**
     * Whether saving the value would leave the field as it is; null when the record has no such column to compare with. An
     * edit that changes nothing is saved at once, so only what is really equal is the same: text letter for letter
     * ("0712" is not "712"), and a number by its value only where the column holds a number.
     */
    private static function same(Model $record, string $field, mixed $now): ?bool
    {
        $stored = $record->getRawOriginal();
        if (! array_key_exists($field, $stored)) {
            return array_key_exists("{$field}_media_id", $stored) ? self::current($record, $field) === $now : null;
        }
        $was = $stored[$field];
        $cast = Str::lower((string) ($record->getCasts()[$field] ?? ''));

        return match (true) {
            $was === null || $now === null => $was === $now,
            is_array($now) => json_encode($record->getAttribute($field)) === json_encode($now),
            ! is_scalar($now) => false,
            is_bool($now) || self::isBoolean($record, $field) => self::sameNumber((int) $was, is_bool($now) ? (int) $now : $now),
            is_int($was) || is_float($was) || preg_match('/^(int|integer|real|float|double|decimal(:.*)?)$/', $cast) === 1,
            is_numeric($was) && self::holdsNumbers($record, $field) => self::sameNumber($was, $now),
            preg_match('/^(immutable_)?date(time)?(:.*)?$/', $cast) === 1 => in_array((string) $was, [(string) $now, "{$now} 00:00:00"], true),
            default => (string) $was === (string) $now,
        };
    }

    /** 1000, "1000.00" and 1000.0 are one number; what is not written plainly ("1e3") is not compared. */
    private static function sameNumber(mixed $was, mixed $now): bool
    {
        $plain = function (mixed $v): ?string {
            if (! preg_match('/^(-?)0*(\d+)(?:\.(\d*?)0*)?$/', (string) $v, $m)) {
                return null;
            }
            $text = $m[2].(($m[3] ?? '') === '' ? '' : ".{$m[3]}");

            return $text === '0' ? '0' : $m[1].$text;
        };

        return $plain($was) !== null && $plain($was) === $plain($now);
    }

    /**
     * Whether the column is a number one. MySQL hands a decimal column back as text ("-3.5000000"), SQLite as a number,
     * so a stored number is known by its column there, not by its PHP type.
     */
    private static function holdsNumbers(Model $record, string $field): bool
    {
        $column = collect(Schema::connection($record->getConnectionName())->getColumns($record->getTable()))->firstWhere('name', $field);

        return preg_match('/^(tiny|small|medium|big)?int(eger)?$|^(decimal|numeric|float|double|real)$/', Str::lower((string) ($column['type_name'] ?? ''))) === 1;
    }

    private static function isBoolean(Model $record, string $field): bool
    {
        return in_array($record->getCasts()[$field] ?? null, ['bool', 'boolean'], true);
    }

    /** What is added to a list and what is taken off it; for a new record, the list. */
    private static function lists(array $was, array $now, bool $exists): array
    {
        // a row of a list reads as its values by name ("Quantity 2, Price 500"), without what only the system reads
        $row = fn (array $x) => implode(', ', array_map(fn ($k, $v) => is_int($k) ? $v : self::inWords($k).' '.$v, array_keys($x), $x));
        $flat = fn (array $v) => array_map(fn ($x) => match (true) {
            is_scalar($x) => (string) $x,
            is_array($x) && array_filter($x, 'is_scalar') !== [] => $row(array_diff_key(array_filter($x, fn ($y) => is_scalar($y) && $y !== ''), ['uuid' => 1])),
            default => (string) json_encode($x),
        }, array_values($v));
        [$was, $now] = [$flat($was), $flat($now)];
        if (! $exists) {
            return [null, self::cut(implode(', ', $now))];
        }

        return [self::cut(implode(', ', array_diff($was, $now))) ?: null, self::cut(implode(', ', array_diff($now, $was))) ?: null];
    }

    /** The label of a field: a key of the web's words, or words. */
    private static function label(string $module, string $field): string
    {
        return FieldLabels::key($module, $field);
    }

    private static function inWords(string $field): string
    {
        return FieldLabels::inWords($field);
    }

    /** A value in words: the name of the record it points at, else the value. */
    private static function name(string $module, Model $record, string $field, mixed $value, array $rules): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $manifest = ModuleRegistry::enabled()[$module]['manifest'] ?? [];
        if (is_string($value) && (array_key_exists("{$field}_media_id", $record->getAttributes()) || self::table($rules[$field] ?? []) === 'media')) {
            return (string) (MediaModel::query()->where('uuid', $value)->value('original_name') ?? '…');
        }
        if (str_ends_with($field, '_status_id') && defined($record::class.'::WORKFLOW')) {
            return app(WorkflowStatuses::class)->rows($record::WORKFLOW)->firstWhere('id', (int) $value)?->label ?? (string) $value;
        }
        $other = $manifest['fields'][$field]['module'] ?? $manifest['references'][$field]['module'] ?? null;
        if (is_string($other) && isset(ModuleRegistry::enabled()[$other])) {
            $model = ModuleActions::model($other);

            return self::nameIn((new $model)->getTable(), $value) ?? (string) $value;
        }
        $relation = Str::camel(preg_replace('/_id$/', '', $field) ?? $field);
        if (str_ends_with($field, '_id') && method_exists($record, $relation) && ($to = $record->{$relation}()) instanceof BelongsTo) {
            return self::nameIn($to->getRelated()->getTable(), $value) ?? (string) $value;
        }
        if (($table = self::table($rules[$field] ?? [])) !== null) {
            return self::nameIn($table, $value) ?? (string) $value;
        }

        return self::cut(trim(html_entity_decode(strip_tags((string) $value))));
    }

    /** The table an exists rule names. */
    private static function table(mixed $rule): ?string
    {
        foreach (is_string($rule) ? explode('|', $rule) : (array) $rule as $one) {
            if (is_string($one) && preg_match('/^exists(?:_in_org)?:([\w.]+)/', $one, $m)) {
                return Str::afterLast($m[1], '.');
            }
        }

        return null;
    }

    private static function nameIn(string $table, mixed $value): ?string
    {
        $by = is_numeric($value) ? 'id' : 'uuid';
        foreach (['name', 'title', 'label', 'number', 'code'] as $column) {
            if (Schema::hasColumn($table, $column) && Schema::hasColumn($table, $by)) {
                $name = DB::table($table)->where($by, $value)->value($column);

                return $name === null ? null : (string) $name;
            }
        }

        return null;
    }

    /** A document's lines that are added, changed or taken away, and its total. */
    private static function lines(Model $record, array $input, array $rules): array
    {
        $c = $record::LINES;
        $vat = app(LineMaths::class)->vatOf($record, array_diff_key($input, ['lines' => 1, 'total' => 1]));
        if ($vat === LineMaths::NONE && in_array('vat', $c['columns'], true)) {
            $input['lines'] = array_map(fn ($line) => ['vat' => 0] + $line, $input['lines']); // as it will be saved
        }
        $say = function (array $line) use ($c, $rules) {
            $parts = [];
            foreach ($c['columns'] as $column) {
                $value = $line[$column] ?? null;
                if ($value === null || $value === '' || ($column === 'disc' && (float) $value === 0.0)) {
                    continue;
                }
                $table = self::table($rules["lines.*.{$column}"] ?? []);
                $parts[$column] = $table !== null ? (self::nameIn($table, $value) ?? (string) $value) : (is_numeric($value) ? self::number((float) $value) : (string) $value);
            }

            return $parts;
        };
        $old = $record->exists ? $record->lines()->get()->keyBy('uuid') : collect();
        // its lines by their place, from 1
        $places = $old->isEmpty() ? [] : array_combine(range(1, $old->count()), $old->keys()->all());
        $rows = [];
        foreach (array_values($input['lines']) as $i => $line) {
            $before = isset($line['uuid']) ? $old->pull($line['uuid']) : null;
            // by its values, not its words: two items may have one name, and no VAT is not the usual rate
            $same = $before && collect($c['columns'])->every(fn (string $column) => ! array_key_exists($column, $line) || self::same($before, $column, $line[$column]) === true);
            if (! $same) {
                $rows[] = ['label' => 'forms.changes.line', 'n' => $i + 1, 'field' => 'lines', 'kind' => 'line', 'was' => $before ? $say($before->only($c['columns'])) : null, 'now' => $say($line)];
            }
        }
        foreach ($old as $gone) {
            $rows[] = ['label' => 'forms.changes.line', 'n' => (int) $gone->getAttribute('position'), 'field' => 'lines', 'kind' => 'line', 'was' => $say($gone->only($c['columns'])), 'now' => null];
        }
        $kept = array_values(array_intersect(array_column($input['lines'], 'uuid'), $places));
        if ($kept !== array_values(array_intersect($places, $kept))) {
            $rows[] = ['label' => 'forms.changes.order', 'field' => 'lines', 'kind' => 'text', 'was' => implode(', ', array_keys(array_intersect($places, $kept))), 'now' => implode(', ', array_map(fn (string $uuid) => array_search($uuid, $places, true), $kept))];
        }
        if ($rows !== [] && ($c['kind'] ?? 'sale') !== 'stock' && self::priced($record)) {
            $total = app(LineMaths::class)->totals(array_values($input['lines']), (bool) ($c['prices_include_vat'] ?? false), [], $vat)['total'];
            $rows[] = ['label' => 'forms.changes.total', 'field' => 'total', 'kind' => 'text', 'was' => $record->exists ? number_format((float) $record->getAttribute('total'), 2) : null, 'now' => number_format($total, 2)];
        }

        return $rows;
    }

    /** A line's column by its name on the document form (docLines.cols), else in words. */
    private static function column(ExportText $text, string $column): string
    {
        $label = $text->t("docLines.cols.{$column}");

        return str_starts_with($label, 'docLines.') ? self::inWords($column) : $label;
    }

    /** 1,000 or 2.5: thousands apart, no empty decimals. */
    private static function number(float $n): string
    {
        $text = number_format($n, 6);

        return rtrim(rtrim($text, '0'), '.');
    }

    private static function cut(string $text): string
    {
        return Str::limit($text, self::TEXT);
    }
}
