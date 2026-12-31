<?php

namespace App\Modules\Core\Work\Imports\Services;

use App\Modules\Kernel\System\WorkflowStatuses\WorkflowStatuses;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Schema;

/**
 * What a cell means for a field: a related record named by one of the field's `by` columns (exactly, case ignored,
 * among the records the user may see), a workflow status by its label or code, or one of a list's values. The user's
 * answers on the Values step come first. Two records with the same name are never guessed between.
 */
final class ImportResolver
{
    /** @var array<string, array{state: string, value?: mixed, candidates?: list<array{id: int|string, label: string}>}> */
    private array $seen = [];

    /** @param  array<string, array<string, int|string|null>>  $answers  field => lowercased cell => what it means */
    public function __construct(private readonly ModuleImport $import, private readonly array $answers = []) {}

    /** Whether $field's cells need resolving (a reference or a choice). */
    public function resolves(array $field): bool
    {
        return $field['refers'] !== null || $field['choices'] !== null;
    }

    /**
     * @return array{state: 'ok'|'unknown'|'ambiguous', value?: mixed, candidates?: list<array{id: int|string, label: string}>}
     */
    public function resolve(array $field, string $cell): array
    {
        $key = mb_strtolower(trim($cell));
        $answer = $this->answers[$field['key']][$key] ?? null;
        if ($answer !== null && $answer !== '') {
            return ['state' => 'ok', 'value' => is_numeric($answer) ? (int) $answer : $answer];
        }

        return $this->seen[$field['key']."\0".$key] ??= $field['refers'] !== null ? $this->record($field, $key) : $this->choice($field, $key);
    }

    /** @return list<array{id: int|string, label: string}> what a choice field may hold (for the Values step and the template) */
    public function options(array $field): array
    {
        if ($field['choices'] === 'workflow' && $this->import->workflow !== null) {
            return app(WorkflowStatuses::class)->rows($this->import->workflow)
                ->map(fn ($s) => ['id' => (int) $s->id, 'label' => $s->labelIn(App::getLocale())])->values()->all();
        }

        if (is_string($field['choices']) && class_exists($field['choices'])) { // choices the product decides: a class with options()
            return app($field['choices'])->options();
        }

        return array_map(fn ($v) => ['id' => (string) $v, 'label' => (string) $v], array_values((array) $field['choices']));
    }

    /** @return list<array{id: int, label: string}> up to $limit records of a reference field's module, by their name */
    public function records(array $field, int $limit = 200): array
    {
        $model = ModuleImport::modelOf((string) $field['refers']);
        if ($model === null) {
            return [];
        }
        $label = $this->labelColumn($field, $model);

        return ModuleImport::scoped($model)->orderBy($label)->limit($limit)->get()
            ->map(fn ($r) => ['id' => (int) $r->getKey(), 'label' => (string) $r->getAttribute($label)])->all();
    }

    private function record(array $field, string $key): array
    {
        $model = ModuleImport::modelOf((string) $field['refers']);
        if ($model === null || $key === '') {
            return ['state' => 'unknown'];
        }
        $table = (new $model)->getTable();
        $columns = array_values(array_filter($field['by'] ?: [$this->labelColumn($field, $model)], fn ($c) => Schema::hasColumn($table, $c)));
        if ($columns === []) {
            return ['state' => 'unknown'];
        }
        $found = ModuleImport::scoped($model)->where(function ($q) use ($columns, $table, $key) {
            foreach ($columns as $c) {
                $q->orWhereRaw("LOWER({$table}.{$c}) = ?", [$key]);
            }
        })->limit(6)->get();
        if ($found->count() === 1) {
            return ['state' => 'ok', 'value' => (int) $found->first()->getKey()];
        }
        if ($found->isEmpty()) {
            return ['state' => 'unknown'];
        }
        $label = $this->labelColumn($field, $model);

        return ['state' => 'ambiguous', 'candidates' => $found->map(fn ($r) => ['id' => (int) $r->getKey(), 'label' => (string) $r->getAttribute($label)])->all()];
    }

    private function choice(array $field, string $key): array
    {
        foreach ($this->options($field) as $o) {
            if (mb_strtolower($o['label']) === $key || mb_strtolower((string) $o['id']) === $key) {
                return ['state' => 'ok', 'value' => $o['id']];
            }
        }
        if ($field['choices'] === 'workflow' && $this->import->workflow !== null) { // the status's code works too ("done")
            foreach (app(WorkflowStatuses::class)->rows($this->import->workflow) as $s) {
                if (mb_strtolower((string) $s->code) === $key || in_array($key, array_map('mb_strtolower', $s->allLabels()), true)) {
                    return ['state' => 'ok', 'value' => (int) $s->id];
                }
            }
        }

        return ['state' => 'unknown'];
    }

    /** The column that names a referred record: the module's search title, else name. */
    private function labelColumn(array $field, string $model): string
    {
        $column = (string) (ModuleRegistry::enabled()[(string) $field['refers']]['manifest']['search']['title'] ?? 'name');

        return Schema::hasColumn((new $model)->getTable(), $column) ? $column : 'name';
    }
}
