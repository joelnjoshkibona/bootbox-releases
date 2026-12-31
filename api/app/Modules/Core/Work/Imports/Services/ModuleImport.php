<?php

namespace App\Modules\Core\Work\Imports\Services;

use App\Platform\Http\SelectController;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Support\Export\ExportText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * A module's import declaration (the "import" block of its module.json): the fields a file may fill, how a cell
 * names a related record or a choice, and the fields that find an existing record. Rows go through the module's own
 * create and edit services, so a row meets the same rules as the module's form.
 */
final class ModuleImport
{
    /**
     * @param  list<array{key: string, label: string, required: bool, by: list<string>, refers: ?string, choices: mixed, normalize: ?string}>  $fields
     * @param  list<string>  $match
     */
    private function __construct(
        public readonly string $module,
        public readonly string $namespace,
        public readonly array $fields,
        public readonly array $match,
        public readonly ?string $workflow,
        private readonly array $services = [],
    ) {}

    /** The module's declaration, or null when it does not import (or is switched off). */
    public static function of(string $module): ?self
    {
        $info = ModuleRegistry::enabled()[$module] ?? null;
        $block = $info['manifest']['import'] ?? null;
        if (! is_array($block)) {
            return null;
        }
        $references = (array) ($info['manifest']['references'] ?? []);
        $fields = [];
        foreach ((array) ($block['fields'] ?? []) as $f) {
            $key = (string) ($f['key'] ?? '');
            $fields[] = [
                'key' => $key,
                'label' => (string) ($f['label'] ?? $key),
                'required' => (bool) ($f['required'] ?? false),
                'by' => array_values(array_map('strval', (array) ($f['by'] ?? []))),
                'refers' => isset($references[$key]['module']) ? (string) $references[$key]['module'] : null,
                'choices' => $f['choices'] ?? null,
                'normalize' => isset($f['normalize']) ? (string) $f['normalize'] : null,
            ];
        }
        $model = $info['namespace']."\\{$module}Model";

        return new self($module, (string) $info['namespace'], $fields, array_values(array_map('strval', (array) ($block['match'] ?? []))),
            class_exists($model) && defined("{$model}::WORKFLOW") ? (string) constant("{$model}::WORKFLOW") : null,
            array_filter(['create' => $block['create'] ?? null, 'edit' => $block['edit'] ?? null], 'is_string'));
    }

    /** @return class-string<Model> */
    public function model(): string
    {
        return "{$this->namespace}\\{$this->module}Model";
    }

    /** The service a new row goes through: the block's "create" (a class in the module's Services), else {Module}CreateService. */
    public function createService(): string
    {
        return "{$this->namespace}\\Services\\".($this->services['create'] ?? "{$this->module}CreateService");
    }

    /** The service an existing record is updated through: the block's "edit", else {Module}EditService. */
    public function editService(): string
    {
        return "{$this->namespace}\\Services\\".($this->services['edit'] ?? "{$this->module}EditService");
    }

    /** The module's records the user may see. */
    public function query(): Builder
    {
        return self::scoped($this->model());
    }

    /** @return ?array{key: string, label: string, required: bool, by: list<string>, refers: ?string, choices: mixed, normalize: ?string} */
    public function field(string $key): ?array
    {
        foreach ($this->fields as $f) {
            if ($f['key'] === $key) {
                return $f;
            }
        }

        return null;
    }

    /** A match field's value the way the module stores it ("0754 000 111" is kept as "+255754000111"), else as typed. */
    public function asStored(string $key, mixed $value): mixed
    {
        $class = $this->field($key)['normalize'] ?? null;

        return $class !== null && is_string($value) ? (app($class)->normalize($value) ?? $value) : $value;
    }

    /** A module's records the user may see, as a module's own lists show them. */
    public static function scoped(string $model): Builder
    {
        // what the user's pickers offer: a location only among their own places, another record by its own scope
        return SelectController::scopeToAccessibleLocations($model::query(), $model);
    }

    /** A referred module's model, when that module is on. */
    public static function modelOf(string $module): ?string
    {
        $info = ModuleRegistry::enabled()[$module] ?? null;
        $model = $info ? $info['namespace']."\\{$module}Model" : null;

        return $model !== null && class_exists($model) ? $model : null;
    }

    /** A field's label in words (the web's own strings, as the exports read them), in $locale or the current one. */
    public static function label(array $field, ?string $locale = null): string
    {
        $text = $locale === null ? ExportText::current() : new ExportText($locale, (string) config('app.timezone'));

        return $text->t($field['label']);
    }

    /** The permission Import asks for. */
    public function permission(): string
    {
        return "{$this->module}.import";
    }
}
