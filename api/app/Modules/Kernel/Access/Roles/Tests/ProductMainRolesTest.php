<?php

namespace App\Modules\Kernel\Access\Roles\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Tests\Support\ProductRoleDoubles\ProductModules;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * a product module declares main roles of its own ("main_roles" in module.json) and any module gives them its
 * permissions ("role_defaults.<key>"). They are seeded like the platform's four (shared, system), held as a member's one
 * main role, listed by GET /roles/main, previewed in View as and offered as approvers.
 */
class ProductMainRolesTest extends TestCase
{
    use WorksInOrganizations;

    private LocationsModel $org;

    private UsersModel $owner;

    protected function setUp(): void
    {
        parent::setUp();
        ProductModules::add('Storerooms', [
            'main_roles' => ['probe_keeper' => ['name' => 'Probe keeper', 'description' => 'Reviews and closes tasks.']],
            'role_defaults' => ['probe_keeper' => ['Media.list', 'Menus.list'], 'viewer' => []],
        ]);
        MainRoles::ensure();
        MainRoles::syncPermissions();
        $this->org = $this->makeOrganization('Kilima Retail');
        $this->owner = $this->makeMember($this->org, RolesModel::OWNER);
    }

    protected function tearDown(): void
    {
        ProductModules::reset();
        parent::tearDown();
    }

    private function modules(array ...$manifests): array
    {
        $out = [];
        foreach ($manifests as $i => $manifest) {
            $out['M'.$i] = ProductModules::entry('M'.$i, $manifest);
        }

        return $out;
    }

    public function test_a_declared_role_is_seeded_as_a_shared_main_role_with_its_base_and_module_defaults(): void
    {
        $role = RolesModel::withoutGlobalScopes()->whereNull('organization_id')->where('role_type', 'system')->where('name', 'Probe keeper')->firstOrFail();

        $this->assertSame('Reviews and closes tasks.', $role->description);
        $this->assertTrue($role->isMain());
        $this->assertContains('Media.list', $role->permissions, 'what a module gives it');
        $this->assertContains('Notifications.list', $role->permissions, 'the Viewer\'s own set it starts from');
        $this->assertNotContains('Menus.list', $role->permissions, 'never a platform tool');
        $this->assertNotContains('Users.create', $role->permissions);
        $this->assertSame('probe_keeper', RolesModel::keyFor('Probe keeper'));
        $this->assertSame((int) $role->id, MainRoles::idFor('probe_keeper'));
        // the platform's four, then the product's (a product's own main roles sit between them and this probe)
        $this->assertSame(['owner', 'admin', 'editor', 'viewer'], array_slice(array_keys(MainRoles::roles()), 0, 4));
        $this->assertSame('probe_keeper', array_key_last(MainRoles::roles()));
    }

    public function test_get_roles_main_lists_the_platform_roles_then_the_products(): void
    {
        $member = $this->makeMember($this->org, RolesModel::VIEWER);
        $rows = $this->getJson('/api/roles/main', $this->asMember($member, $this->org))->assertOk()->json('data');

        $this->assertSame(['owner', 'admin', 'editor', 'viewer'], array_slice(array_column($rows, 'key'), 0, 4));
        $this->assertSame('probe_keeper', end($rows)['key']);
        $last = end($rows);
        $this->assertSame(['Probe keeper', 'Reviews and closes tasks.', true, false, true], [$last['name'], $last['description'], $last['product'], $last['owner_only'], $last['previewable']]);
    }

    public function test_a_member_is_invited_with_it_and_holds_it_as_the_one_main_role(): void
    {
        $this->postJson('/api/users/invite', ['contact' => 'store@example.com', 'main_role' => 'probe_keeper', 'locations' => [$this->org->uuid]], $this->asMember($this->owner, $this->org))
            ->assertCreated()->assertJsonPath('data.user.main_role.key', 'probe_keeper')->assertJsonPath('data.user.main_role.label', 'Probe keeper');

        $user = UsersModel::where('email', 'store@example.com')->firstOrFail();
        $rows = UserLocationsModel::withoutGlobalScopes()->where('user_id', $user->id)->get();
        $this->assertCount(1, $rows->where('is_primary', true));
        $this->assertSame(MainRoles::idFor('probe_keeper'), (int) $rows->firstWhere('is_primary', true)->role_id);
    }

    public function test_the_organization_list_names_it_for_the_apps(): void
    {
        $member = $this->makeMember($this->org, 'probe_keeper');
        $this->app['auth']->forgetGuards();
        $mine = collect($this->getJson('/api/organizations/mine', $this->asMember($member, $this->org))->assertOk()->json('data'))->firstWhere('slug', $this->org->slug);

        $this->assertSame(['probe_keeper', 'Probe keeper'], [$mine['role'], $mine['role_name']], 'the apps show the name: a product role has no translation');
    }

    public function test_view_as_previews_it_and_approval_workflows_offer_it(): void
    {
        $this->needsModule('ViewAs');
        $headers = $this->asMember($this->owner, $this->org);
        $this->getJson('/api/view-as/preview?main_role=probe_keeper', $headers)->assertOk();
        $this->getJson('/api/view-as/preview?main_role=owner', $headers)->assertStatus(422);

        $groups = $this->getJson('/api/request-types/approver-options', $headers)->assertOk()->json('data');
        $main = collect($groups)->firstWhere('group', 'Main roles')['options'];
        $this->assertContains('probe_keeper', array_column($main, 'id'));
        $this->assertContains('Probe keeper (main role)', array_column($main, 'label'));
    }

    public function test_a_repeated_key_fails_loudly(): void
    {
        $this->expectExceptionMessage("main_roles: 'storekeeper' is declared by both module M0 and module M1");
        MainRoles::roles($this->modules(['main_roles' => ['storekeeper' => ['name' => 'Storekeeper']]], ['main_roles' => ['storekeeper' => ['name' => 'Store keeper']]]));
    }

    public function test_a_platform_key_or_name_fails_loudly(): void
    {
        foreach ([
            [['viewer' => ['name' => 'Reader']], "'viewer' is a platform role"],
            [['developer' => ['name' => 'Dev']], "'developer' is a platform role"],
            [['reader' => ['name' => 'Viewer']], "the name 'Viewer' is already a main role's"],
            [['Store Keeper' => ['name' => 'Store keeper']], 'must be lower-case letters'],
            [['reader' => []], "'reader' needs a name"],
            [['reader' => ['name' => 'Reader', 'base' => 'admin']], "has base 'admin'"],
        ] as [$declared, $message]) {
            try {
                MainRoles::roles($this->modules(['main_roles' => $declared]));
                $this->fail("expected: {$message}");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
    }

    public function test_role_defaults_for_a_role_no_module_declares_fails_loudly(): void
    {
        $this->expectExceptionMessage("role_defaults in module M0: no main role 'field_officer'");
        MainRoles::roles($this->modules(['role_defaults' => ['field_officer' => ['M0.list']]]));
    }

    public function test_a_base_of_none_starts_empty_and_editor_starts_from_the_editors_own_set(): void
    {
        $roles = MainRoles::roles($this->modules(['main_roles' => ['clerk' => ['name' => 'Clerk', 'base' => 'none'], 'lead' => ['name' => 'Lead', 'base' => 'editor']]]));

        $this->assertSame([], $roles['clerk'][2]);
        $this->assertSame(MainRoles::ROLES['editor'][2], $roles['lead'][2]);
    }

    public function test_a_role_can_start_with_other_modules_permissions_but_never_a_platform_tools(): void
    {
        $roles = MainRoles::roles($this->modules(['main_roles' => ['keeper' => ['name' => 'Keeper', 'base' => 'none', 'permissions' => ['Settings.list', 'Settings.list']]]]));
        $this->assertSame(['Settings.list'], $roles['keeper'][2], 'e.g. to open the Settings page for the module tab it keeps');

        $this->expectExceptionMessage("main_roles in module M0: 'keeper' cannot hold the platform tool permission 'Logs.list'");
        MainRoles::roles($this->modules(['main_roles' => ['keeper' => ['name' => 'Keeper', 'permissions' => ['Logs.list']]]]));
    }

    public function test_a_listed_permission_must_be_a_permission_name(): void
    {
        $this->expectExceptionMessage("main_roles in module M0: 'keeper' lists '\"settings\"', not a permission name (Module.action)");
        MainRoles::roles($this->modules(['main_roles' => ['keeper' => ['name' => 'Keeper', 'permissions' => ['settings']]]]));
    }
}
