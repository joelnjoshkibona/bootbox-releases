<?php

namespace App\Modules\Kernel\Access\Permissions\Tests;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** the migration turns stored permission ids into names, dropping ids that no longer exist, and back. */
class StorePermissionsAsNamesMigrationTest extends TestCase
{
    private function migration(string $file): object
    {
        $path = str_contains($file, '000002') ? 'Roles' : 'Permissions';

        return require base_path("app/Modules/Kernel/Access/{$path}/Migrations/{$file}");
    }

    public function test_up_converts_ids_to_names_drops_unknown_ids_and_is_idempotent_and_down_converts_back(): void
    {
        $list = PermissionsModel::where('name', 'Countries.list')->value('id');
        $view = PermissionsModel::where('name', 'Countries.view')->value('id');
        $role = RolesModel::create(['name' => 'Legacy', 'role_type' => 'custom', 'status_id' => StatusesModel::ACTIVE, 'permissions' => [], 'created_by_id' => UsersModel::SYSTEM]);
        $location = CurrentOrganization::instance()->get();
        $row = UserLocationsModel::create(['user_id' => UsersModel::factory()->create()->id, 'location_id' => $location->id, 'role_id' => $role->id, 'is_primary' => true, 'roles' => [$role->id], 'created_by_id' => UsersModel::SYSTEM]);

        DB::table('roles')->where('id', $role->id)->update(['permissions' => json_encode([$list, $view, 999999])]);
        DB::table('user_locations')->where('id', $row->id)->update(['granted_permissions' => json_encode([$list]), 'denied_permissions' => json_encode([$view, 999999])]);

        $migration = $this->migration('2026_10_14_000001_store_permissions_as_names.php');
        $migration->up();
        $migration->up(); // idempotent

        $this->assertSame(['Countries.list', 'Countries.view'], $role->fresh()->permissions);
        $this->assertSame(['Countries.list'], $row->fresh()->granted_permissions);
        $this->assertSame(['Countries.view'], $row->fresh()->denied_permissions);
        $this->assertSame([$role->id], $row->fresh()->roles, 'custom role ids stay ids');

        $migration->down();

        $this->assertSame([$list, $view], $role->fresh()->permissions);
        $this->assertSame([$list], $row->fresh()->granted_permissions);
    }

    public function test_menu_permissions_leave_every_organization_role_but_not_the_developer_role(): void
    {
        $role = RolesModel::create(['name' => 'Legacy', 'role_type' => 'custom', 'status_id' => StatusesModel::ACTIVE, 'permissions' => ['Menus.list', 'Countries.list'], 'created_by_id' => UsersModel::SYSTEM]);

        $this->migration('2026_10_14_000002_remove_menu_permissions_from_organisation_roles.php')->up(); // a migration keeps its file name (glossary: allow)

        $this->assertSame(['Countries.list'], $role->fresh()->permissions);
        $developer = RolesModel::withoutGlobalScopes()->find(RolesModel::DEVELOPER);
        $this->assertNotEmpty(preg_grep('/^Menus\\./', $developer->permissions));
    }
}
