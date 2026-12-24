<?php

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Users had an import route that checked each row and created no one. It is gone with its template, so its permission
 * leaves the catalog, and every role and direct grant that still lists it loses it. Idempotent: a database that never
 * had it is left as it is.
 */
return new class extends Migration
{
    public const REMOVED = ['Users.import'];

    private const COLUMNS = [
        'roles' => ['permissions', 'removed_permissions'],
        'user_locations' => ['granted_permissions', 'denied_permissions'],
    ];

    public function up(): void
    {
        $changed = DB::table('permissions')->whereIn('name', self::REMOVED)->delete() > 0;

        foreach (self::COLUMNS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $columns = array_values(array_filter($columns, fn ($column) => Schema::hasColumn($table, $column)));
            if (! $columns) {
                continue;
            }
            DB::table($table)->orderBy('id')->each(function ($row) use ($table, $columns, &$changed) {
                $update = [];
                foreach ($columns as $column) {
                    $list = $row->{$column} === null ? null : json_decode((string) $row->{$column}, true);
                    if (! is_array($list)) {
                        continue;
                    }
                    $kept = array_values(array_filter($list, fn ($name) => ! in_array($name, self::REMOVED, true)));
                    if (count($kept) !== count($list)) {
                        $update[$column] = json_encode($kept);
                    }
                }
                if ($update) {
                    DB::table($table)->where('id', $row->id)->update($update);
                    $changed = true;
                }
            });
        }

        if ($changed) {
            app(EffectivePermissionService::class)->bump();
        }
    }

    public function down(): void
    {
        // Nothing to restore: the routes these permissions guarded no longer exist.
    }
};
