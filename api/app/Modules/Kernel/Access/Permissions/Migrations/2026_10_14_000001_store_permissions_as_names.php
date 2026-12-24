<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * roles.permissions and user_locations.granted_permissions / denied_permissions hold
 * permission NAMES (Module.action), not ids. Ids that no longer exist in the permissions table
 * are dropped. Idempotent: values that are already names are kept; down() converts back to ids.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'roles' => ['permissions'],
        'user_locations' => ['granted_permissions', 'denied_permissions'],
    ];

    public function up(): void
    {
        $byId = DB::table('permissions')->pluck('name', 'id')->all();
        $names = array_flip($byId);

        $this->convert(fn ($value) => match (true) {
            is_int($value), is_string($value) && ctype_digit($value) => $byId[(int) $value] ?? null,
            is_string($value) => isset($names[$value]) ? $value : null,
            default => null,
        });
    }

    public function down(): void
    {
        $ids = DB::table('permissions')->pluck('id', 'name')->all();

        $this->convert(fn ($value) => is_string($value) && ! ctype_digit($value) ? ($ids[$value] ?? null) : (is_int($value) ? $value : null));
    }

    private function convert(callable $map): void
    {
        foreach (self::COLUMNS as $table => $columns) {
            DB::table($table)->orderBy('id')->each(function ($row) use ($table, $columns, $map) {
                $update = [];
                foreach ($columns as $column) {
                    $raw = $row->{$column};
                    if ($raw === null) {
                        continue;
                    }
                    $list = json_decode($raw, true);
                    if (! is_array($list)) {
                        continue;
                    }
                    $converted = array_values(array_unique(array_filter(array_map($map, $list), fn ($v) => $v !== null)));
                    if ($converted !== $list) {
                        $update[$column] = json_encode($converted);
                    }
                }
                if ($update) {
                    DB::table($table)->where('id', $row->id)->update($update);
                }
            });
        }
    }
};
