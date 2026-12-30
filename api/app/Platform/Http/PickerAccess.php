<?php

namespace App\Platform\Http;

use App\Platform\Modules\ModuleRegistry;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;

/**
 * Who may use a module's picker (/select/{module}): whoever may list its records, and whoever may create or edit records
 * of a module that names it in its module.json ("picks": ["Customers"]). The form that picks says so, so a user who may
 * edit an order can choose its customer without seeing the customers' list.
 */
class PickerAccess
{
    /** What a picker shows of a record: all that someone without the list permission reads of it. */
    private const SHOWN = ['id', 'uuid', 'name', 'label', 'sub', 'archived', 'deleted', 'restricted'];

    public static function lists(string $module): bool
    {
        return Gate::allows('permission', ["{$module}.list"]);
    }

    /** Whether the user fills in a form that picks this module's records. */
    public static function picks(string $module): bool
    {
        return collect(self::permissions($module))->skip(1)->contains(fn (string $p) => Gate::allows('permission', [$p]));
    }

    /** @return list<string> the permissions that open the picker, any one of them; the list permission first */
    public static function permissions(string $module): array
    {
        $permissions = ["{$module}.list"];
        foreach (ModuleRegistry::enabled() as $key => $picking) {
            if (in_array($module, (array) ($picking['manifest']['picks'] ?? []), true)) {
                array_push($permissions, "{$key}.create", "{$key}.edit");
            }
        }

        return $permissions;
    }

    public static function shown(array $item): array
    {
        return Arr::only($item, self::SHOWN);
    }
}
