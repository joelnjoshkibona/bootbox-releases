<?php

namespace App\Platform\Forms;

use App\Platform\Modules\ModuleRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * A module's create form opened with settings (the web's openForm): some fields locked (shown, fixed) or hidden (not
 * shown, fixed). The module names the fields that may be fixed in its module.json, each with the module its value
 * refers to, or null for a plain value:
 *
 *   "form_context": { "parent_id": "Locations", "location_type_id": "LocationTypes", "code": null }
 *
 * A reference arrives as the record's uuid (or id), the way a link carries it, and must be a record the user can see
 * (the referred module's record scope); a plain value is taken as it is. The check runs twice: before the form opens
 * (GET …/create/check, CreateCheckController) and on save (FormContextOnCreate), so editing a link changes nothing.
 */
final class FormContext
{
    /** @param  array<string, string|null>  $fields  the module's form_context declaration */
    public function __construct(private readonly string $module, private readonly array $fields) {}

    public static function for(string $module): self
    {
        return new self($module, ModuleRegistry::enabled()[$module]['manifest']['form_context'] ?? []);
    }

    /**
     * The fixed fields resolved, or the first refusal.
     *
     * @param  array{lock?: array<string, mixed>, hide?: array<string, mixed>}  $context
     * @return array{fixed: array<string, array{how: string, value: mixed, id: int|null, uuid: string|null, label: string}>, refused: array{field: string, message: string}|null}
     */
    public function resolve(array $context): array
    {
        $fixed = [];
        foreach (['lock', 'hide'] as $how) {
            foreach ((array) ($context[$how] ?? []) as $field => $value) {
                $field = (string) $field;
                if (! array_key_exists($field, $this->fields)) {
                    return ['fixed' => [], 'refused' => ['field' => $field, 'message' => __('messages.form_field_not_fixable', ['field' => self::label($field)])]];
                }
                $refers = $this->fields[$field];
                if ($refers === null) {
                    $fixed[$field] = ['how' => $how, 'value' => $value, 'id' => null, 'uuid' => null, 'label' => (string) $value];

                    continue;
                }
                $record = $this->record($refers, $value);
                if ($record === null) {
                    return ['fixed' => [], 'refused' => ['field' => $field, 'message' => __('messages.form_field_unseen', ['field' => self::label($field)])]];
                }
                $fixed[$field] = ['how' => $how, 'value' => (int) $record->getKey(), 'id' => (int) $record->getKey(), 'uuid' => $record->getAttribute('uuid'), 'label' => $this->title($refers, $record)];
            }
        }

        return ['fixed' => $fixed, 'refused' => null];
    }

    /**
     * The fields whose sent value is not the fixed one, each with its message.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, array{value: mixed}>  $fixed
     * @return array<string, string>
     */
    public static function changed(array $data, array $fixed): array
    {
        $errors = [];
        foreach ($fixed as $field => $f) {
            if (array_key_exists($field, $data) && (string) $data[$field] !== (string) $f['value']) {
                $errors[$field] = __('messages.form_field_fixed', ['field' => self::label($field)]);
            }
        }

        return $errors;
    }

    /** A field's name in words: the validation attribute when there is one, else "parent_id" as "Parent". */
    public static function label(string $field): string
    {
        $key = "validation.attributes.{$field}";
        $named = __($key);

        return $named !== $key ? (string) $named : Str::headline(Str::beforeLast($field, '_id'));
    }

    private function record(string $module, mixed $value): ?Model
    {
        $info = ModuleRegistry::enabled()[$module] ?? null;
        $model = $info ? $info['namespace']."\\{$module}Model" : null;
        if ($model === null || ! class_exists($model) || $value === null || $value === '') {
            return null;
        }
        $query = method_exists($model, 'applyRecordScope') ? $model::applyRecordScope($model::query()) : $model::query();

        return is_numeric($value) ? $query->whereKey((int) $value)->first() : $query->where('uuid', (string) $value)->first();
    }

    private function title(string $module, Model $record): string
    {
        $column = ModuleRegistry::enabled()[$module]['manifest']['search']['title'] ?? 'name';

        return (string) ($record->getAttribute($column) ?? $record->getAttribute('name') ?? $record->getKey());
    }

    public function module(): string
    {
        return $this->module;
    }
}
