<?php

namespace App\Platform\Forms;

use App\Platform\Modules\ModuleRegistry;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** The RecordFields the enabled modules declare for one module's records ("record_fields" in module.json). */
class DeclaredFields
{
    /** @return list<RecordFields> */
    public static function for(string $module): array
    {
        $found = [];
        foreach (ModuleRegistry::enabled() as $key => $declaring) {
            $class = $declaring['manifest']['record_fields'][$module] ?? null;
            if ($class === null) {
                continue;
            }
            $fields = app($class); // a product may bind its own class in its place
            if (! $fields instanceof RecordFields) {
                throw new LogicException("{$key} declares {$class} as fields of {$module}, which is not a RecordFields");
            }
            $found[] = $fields;
        }

        return $found;
    }

    /** @return array<string, array> */
    public static function rules(string $module): array
    {
        return array_merge([], ...array_map(fn (RecordFields $f) => $f->rules(), self::for($module)));
    }

    public static function resolve(string $module, array $valid, ?Model $current = null): array
    {
        foreach (self::for($module) as $fields) {
            $valid = $fields->resolve($valid, $current);
        }

        return $valid;
    }

    /** @return array<string, mixed> */
    public static function view(string $module, Model $model): array
    {
        return array_merge([], ...array_map(fn (RecordFields $f) => $f->view($model), self::for($module)));
    }
}
