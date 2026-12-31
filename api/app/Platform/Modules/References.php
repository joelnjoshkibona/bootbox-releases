<?php

namespace App\Platform\Modules;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The rows other modules keep that point at one module's records, so its delete check can count them without naming
 * those modules: a module declares `"refers_to": { "Locations": { "requests": "location_id" } }` in its module.json
 * (its table, the column, the module the column points at). A switched-off module counts for nothing.
 */
class References
{
    /** @return list<array{module: string, table: string, column: string}> */
    public static function to(string $module): array
    {
        $found = [];
        foreach (ModuleRegistry::enabled() as $key => $declaring) {
            foreach ((array) ($declaring['manifest']['refers_to'][$module] ?? []) as $table => $column) {
                $found[] = ['module' => $key, 'table' => $table, 'column' => $column];
            }
        }

        return $found;
    }

    /**
     * What the rows of one table point at, as declared by the modules that keep them.
     *
     * @return list<array{module: string, column: string}>
     */
    public static function from(string $table): array
    {
        $found = [];
        foreach (ModuleRegistry::enabled() as $declaring) {
            foreach ((array) ($declaring['manifest']['refers_to'] ?? []) as $module => $columns) {
                foreach ((array) $columns as $of => $column) {
                    if ($of === $table) {
                        $found[] = ['module' => (string) $module, 'column' => (string) $column];
                    }
                }
            }
        }

        return $found;
    }

    /**
     * Each declared reference to one record that is in use, with its count (rows in the trash do not count).
     *
     * @return list<array{module: string, table: string, count: int}>
     */
    public static function counts(string $module, int $id): array
    {
        $out = [];
        foreach (self::to($module) as $ref) {
            $query = DB::table($ref['table'])->where($ref['column'], $id);
            if (Schema::hasColumn($ref['table'], 'deleted_at')) {
                $query->whereNull('deleted_at');
            }
            if (($count = $query->count()) > 0) {
                $out[] = ['module' => $ref['module'], 'table' => $ref['table'], 'count' => $count];
            }
        }

        return $out;
    }
}
