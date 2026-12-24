<?php

namespace App\Modules\Kernel\Access\Roles\Tests;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The four main roles are system data, present after a plain (non-demo) seed, with the prototype's permission sets. */
class MainRolesSeedTest extends TestCase
{
    private function role(string $name): RolesModel
    {
        return RolesModel::withoutGlobalScopes()->whereNull('organization_id')->where('role_type', 'system')->where('name', $name)->firstOrFail();
    }

    private function names(RolesModel $role): array
    {
        return $role->permissions;
    }

    public function test_a_plain_seed_creates_owner_admin_editor_and_viewer_as_shared_system_roles(): void
    {
        foreach (['Owner', 'Admin', 'Editor', 'Viewer'] as $name) {
            $role = $this->role($name);
            $this->assertNull($role->organization_id);
            $this->assertSame(1, RolesModel::withoutGlobalScopes()->where('name', $name)->count());
        }
        $this->assertNull(RolesModel::withoutGlobalScopes()->where('name', 'Branch supervisor')->first(), 'custom roles stay demo data');
        // and every main role a product module declares, seeded the same way
        foreach (MainRoles::productKeys() as $key) {
            $this->assertNull($this->role(MainRoles::roles()[$key][0])->organization_id);
        }
    }

    public function test_owner_and_admin_hold_every_permission(): void
    {
        $this->needsModule('Requests'); // the full catalog
        $this->needsModule('Reports'); // the full catalog
        $this->needsModule('Announcements'); // the full catalog
        $this->needsModule('PhoneReleases'); // the full catalog
        // Every permission an organization role may hold: the catalog minus the platform tools (Menus.*, logs, queue, scheduled tasks, the notification actions and their messages).
        $all = PermissionsModel::whereNotIn('module', MainRoles::platformOnlyModules())->count();

        $this->assertCount($all, $this->role('Owner')->permissions);
        $this->assertCount($all, $this->role('Admin')->permissions);
        $this->assertGreaterThan(140, $all);
    }

    public function test_no_organization_role_holds_menu_management_but_the_developer_role_does(): void
    {
        // Menu Management is a platform tool.
        foreach (['Owner', 'Admin', 'Editor', 'Viewer'] as $name) {
            $this->assertSame([], preg_grep('/^Menus\\./', $this->role($name)->permissions), "{$name} must not hold Menus.*");
        }
        $this->assertNotEmpty(preg_grep('/^Menus\\./', RolesModel::withoutGlobalScopes()->find(RolesModel::DEVELOPER)->permissions));
    }

    public function test_editor_and_viewer_follow_the_prototype(): void
    {
        $this->needsModule('Calendar');
        // the platform's own Viewer set, plus whatever a product's modules give the Viewer in their module.json
        $viewer = $this->names($this->role('Viewer'));
        $fromModules = MainRoles::permissionNames(MainRoles::moduleDefaults(RolesModel::VIEWER));
        $this->assertEqualsCanonicalizing(['Reports.list', 'Notifications.list', 'Requests.list', 'Requests.view', 'Requests.act', 'Notifications.view', 'Reports.view', 'Calendar.list'], array_values(array_diff($viewer, $fromModules))); // Calendar.list: every member sees the calendar
        $this->assertSame([], array_values(array_diff($fromModules, $viewer)), 'the Viewer holds every module default');

        $editor = $this->names($this->role('Editor'));
        foreach (['Users.list', 'Locations.list', 'Countries.list', 'Reports.list', 'Media.list', 'Notifications.list', 'Requests.list', 'Requests.create', 'ApprovalDelegations.list', 'Calendar.list'] as $permission) {
            $this->assertContains($permission, $editor);
        }
        foreach (['Users.impersonate', 'Roles.list', 'Menus.list', 'Settings.list', 'Users.create', 'Locations.create'] as $permission) {
            $this->assertNotContains($permission, $editor);
        }
    }

    public function test_the_permission_catalog_has_every_name_the_menu_and_this_phase_use(): void
    {
        $this->needsModule('Requests');
        $this->needsModule('Reports');
        $this->needsModule('Announcements');
        $this->needsModule('PhoneReleases');
        foreach (['Users.list', 'Users.impersonate', 'Roles.list', 'Permissions.list', 'Locations.list', 'Countries.list',
            'Requests.list', 'PhoneReleases.list', 'Reports.list', 'Logs.list', 'Notifications.list', 'Announcements.send', 'Media.list'] as $name) {
            $this->assertTrue(PermissionsModel::where('name', $name)->exists(), "{$name} is missing");
        }
    }

    public function test_reseeding_keeps_a_edited_editor_but_refreshes_owner_and_admin(): void
    {
        $editor = $this->role('Editor');
        $editor->update(['permissions' => ['Reports.list']]);
        $this->role('Owner')->update(['permissions' => []]);

        MainRoles::ensure();
        MainRoles::syncPermissions();

        $this->assertCount(1, $this->role('Editor')->permissions);
        $this->assertCount(PermissionsModel::whereNotIn('module', MainRoles::platformOnlyModules())->count(), $this->role('Owner')->permissions);
        $this->assertSame(1, RolesModel::withoutGlobalScopes()->where('name', 'Owner')->count());
    }

    public function test_creating_an_organization_reuses_the_seeded_owner_role_and_fails_clearly_without_it(): void
    {
        Sanctum::actingAs(UsersModel::factory()->create());
        $owner = $this->role('Owner');

        $this->postJson('/api/organizations/create', ['name' => 'Mwanga Seeds', 'slug' => 'mwanga-seeds'])->assertCreated();
        $this->assertSame($owner->id, (int) DB::table('user_locations')->latest('created_at')->value('role_id'));

        DB::table('roles')->where('id', $owner->id)->delete();
        $response = $this->postJson('/api/organizations/create', ['name' => 'Second Seeds', 'slug' => 'second-seeds']);

        $this->assertGreaterThanOrEqual(400, $response->status());
        $this->assertStringContainsString('Owner role is missing', (string) $response->getContent());
        $this->assertSame(0, RolesModel::withoutGlobalScopes()->where('name', 'Owner')->count(), 'no role is invented on the fly');
    }
}
