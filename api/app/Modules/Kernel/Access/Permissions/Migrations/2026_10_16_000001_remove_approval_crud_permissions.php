<?php

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * approvals go through the engine only, so the platform removed the edit, delete and bulk routes of Requests and every
 * route of RequestApprovals. Their permissions leave the catalog here, and every role and direct grant that still
 * lists them loses them. Idempotent: a database that never had them is left as it is.
 */
return new class extends Migration
{
    public const REMOVED = [
        'Requests.edit', 'Requests.delete', 'Requests.bulkAction',
        'RequestApprovals.list', 'RequestApprovals.create', 'RequestApprovals.view',
        'RequestApprovals.edit', 'RequestApprovals.delete', 'RequestApprovals.bulkAction',
    ];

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
