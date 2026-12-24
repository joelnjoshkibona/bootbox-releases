<?php

namespace App\Modules\Core\Approvals\Requests\Tests;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** the approval CRUD permissions whose routes were removed are not in the catalog, and existing databases lose them. */
class ApprovalPermissionsCleanupTest extends TestCase
{
    private const MIGRATION = __DIR__.'/../../../../Kernel/Access/Permissions/Migrations/2026_10_16_000001_remove_approval_crud_permissions.php';

    private function removed(): array
    {
        return (require self::MIGRATION)::REMOVED;
    }

    public function test_a_seed_lists_no_approval_crud_permission(): void
    {
        $this->assertSame([], PermissionsModel::query()->whereIn('name', $this->removed())->pluck('name')->all());
        $this->assertSame(0, PermissionsModel::query()->where('module', 'RequestApprovals')->count());
        foreach (['Requests.list', 'Requests.view', 'Requests.create', 'Requests.act'] as $kept) {
            $this->assertTrue(PermissionsModel::query()->where('name', $kept)->exists(), "$kept stays");
        }
        foreach (RolesModel::withoutGlobalScopes()->get() as $role) {
            $this->assertSame([], array_values(array_intersect((array) $role->permissions, $this->removed())), "role {$role->name}");
        }
    }

    public function test_the_migration_takes_them_out_of_an_existing_database(): void
    {
        foreach ($this->removed() as $name) {
            DB::table('permissions')->insert(['name' => $name, 'title' => $name, 'module' => strstr($name, '.', true), 'created_by_id' => 1]);
        }
        $role = RolesModel::withoutGlobalScopes()->whereNull('organization_id')->where('name', 'Editor')->firstOrFail();
        DB::table('roles')->where('id', $role->id)->update([
            'permissions' => json_encode(['Tasks.list', 'Requests.edit', 'RequestApprovals.list']),
            'removed_permissions' => json_encode(['Requests.delete', 'Tasks.create']),
        ]);
        $grant = DB::table('user_locations')->first();
        if ($grant) {
            DB::table('user_locations')->where('id', $grant->id)->update([
                'granted_permissions' => json_encode(['Requests.bulkAction', 'Tasks.list']),
                'denied_permissions' => json_encode(['RequestApprovals.view']),
            ]);
        }

        $migration = require self::MIGRATION;
        $migration->up();
        $migration->up(); // idempotent

        $this->assertSame(0, DB::table('permissions')->whereIn('name', $this->removed())->count());
        $row = DB::table('roles')->where('id', $role->id)->first();
        $this->assertSame(['Tasks.list'], json_decode($row->permissions, true));
        $this->assertSame(['Tasks.create'], json_decode($row->removed_permissions, true));
        if ($grant) {
            $row = DB::table('user_locations')->where('id', $grant->id)->first();
            $this->assertSame(['Tasks.list'], json_decode($row->granted_permissions, true));
            $this->assertSame([], json_decode($row->denied_permissions, true));
        }
    }
}
