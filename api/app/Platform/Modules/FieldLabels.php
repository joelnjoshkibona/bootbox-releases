<?php

namespace App\Platform\Modules;

use App\Platform\Support\Export\ExportText;
use Illuminate\Support\Str;

/**
 * A module's field by the name its form gives it, wherever the platform names a field to a user (what a request would
 * save, what History says changed).
 *
 * The name is the web's own words: module.json `"fields": { "due_date": "tasks.form.due" }` (or
 * `{ "label": …, "module": "Roles" }`), else the label the module's import block gives the field, else the column in
 * words ("Due date"). A file's column (`photo_media_id`) is named as its field (`photo`). The keys reach the API in
 * every language through lang/<code>/exports.json (web/scripts/export-strings.mjs), so no module lists them twice.
 */
final class FieldLabels
{
    /** The field's label: a key of the web's words, or words. */
    public static function key(string $module, string $field): string
    {
        $manifest = ModuleRegistry::enabled()[$module]['manifest'] ?? [];
        foreach (array_unique([$field, (string) preg_replace('/_media_id$/', '', $field)]) as $name) {
            $own = $manifest['fields'][$name] ?? null;
            $label = (is_array($own) ? ($own['label'] ?? null) : $own)
                ?? collect($manifest['import']['fields'] ?? [])->firstWhere('key', $name)['label'] ?? null;
            if (is_string($label) && $label !== '') {
                return $label;
            }
        }

        return self::inWords($field);
    }

    /** The field's label in the reader's language; a key with no words is the column in words, never the key. */
    public static function say(string $module, string $field, ?ExportText $text = null): string
    {
        $key = self::key($module, $field);
        $label = ($text ?? ExportText::current())->t($key);

        return $label === $key && str_contains($key, '.') ? self::inWords($field) : $label;
    }

    /** "due_date" → "Due date", "location_id" → "Location", "photo_media_id" → "Photo". */
    public static function inWords(string $field): string
    {
        return Str::ucfirst(Str::lower(Str::headline(preg_replace('/_(media_id|id|uuid)$/', '', $field) ?? $field)));
    }

    /** The module a model belongs to ({namespace}\{Key}Model), or null. */
    public static function moduleOf(string $modelClass): ?string
    {
        foreach (ModuleRegistry::enabled() as $key => $module) {
            if (ltrim($modelClass, '\\') === $module['namespace']."\\{$key}Model") {
                return $key;
            }
        }

        return null;
    }
}
