<?php

namespace App\Modules\Kernel\Content\Menus\Tests;

use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Modules\Kernel\Content\Menus\Seeders\MenusSeeder;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Platform\Modules\ModuleRegistry;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** GET /menus/mine: the active tree as the web MenuNode, `visible` computed for the user. */
class MenusMineTest extends TestCase
{
    use WorksInOrganizations;

    private function tree(array $headers): array
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders($headers)->getJson('/api/menus/mine')->assertOk()->json('data');
    }

    private function find(array $tree, string $title): ?array
    {
        foreach ($tree as $node) {
            if ($node['title'] === $title) {
                return $node;
            }
            if ($found = $this->find($node['children'], $title)) {
                return $found;
            }
        }

        return null;
    }

    /** @return string[] the titles of a product's (Custom) modules' menu entries and sections */
    private function productTitles(): array
    {
        return collect(ModuleRegistry::all())->filter(fn ($m) => $m['tier'] === 'Custom')
            ->flatMap(fn ($m) => array_merge(array_column(MenusSeeder::entries($m), 'title'), array_column($m['manifest']['menu_sections'] ?? [], 'title')))
            ->values()->all();
    }

    public function test_it_returns_the_prototype_tree_in_the_web_node_shape(): void
    {
        $this->needsModule('Calendar');
        $this->needsModule('Dashboard');
        $org = $this->makeOrganization('Kilima Retail');
        $tree = $this->tree($this->asUserIn($this->makeUserIn($org, 'owner'), $org));

        // the platform's entries; a product's own links and sections (Custom modules) are not part of this tree
        $product = $this->productTitles();
        $this->assertSame(
            [__('menus.Dashboard'), 'Users and access', __('menus.Locations'), 'Approvals', 'Calendar', 'Reports', 'System', 'Configuration'], // Calendar: the organization's calendar page
            array_values(array_diff(array_column($tree, 'title'), $product))
        );
        $this->assertSame(['id', 'title', 'icon', 'route', 'mode', 'animation', 'group_label', 'permission', 'permission_title', 'visible', 'children'], array_keys($tree[0]));

        $dashboard = $tree[0];
        $this->assertSame(['title' => __('menus.Dashboard'), 'icon' => 'LayoutDashboard', 'route' => '', 'mode' => null, 'permission' => null, 'visible' => true, 'children' => []],
            array_intersect_key($dashboard, array_flip(['title', 'icon', 'route', 'mode', 'permission', 'visible', 'children'])));

        $access = $this->find($tree, 'Users and access');
        $this->assertSame('dropdown', $access['mode']);
        $this->assertSame('default', $access['animation']);
        $this->assertNull($access['route']);
        $this->assertNull($access['permission']);
        $this->assertSame(['Users', 'Roles', 'Permissions'], array_column($access['children'], 'title'));

        $users = $this->find($tree, 'Users');
        $this->assertSame(['users', 'Users.list', 'Can list Users', 'Users'], [$users['route'], $users['permission'], $users['permission_title'], $users['icon']]);

        $system = $this->find($tree, 'System');
        $this->assertSame('panel', $system['mode']);
        $this->assertSame(['Monitoring', 'Monitoring', 'Monitoring', 'Monitoring', 'Messaging', 'Content', 'Content'], array_column($system['children'], 'group_label'));
        $this->assertSame('scheduled-tasks', $this->find($tree, 'Scheduled Tasks')['route']);
    }

    public function test_an_owner_sees_everything_a_viewer_sees_only_what_their_role_holds(): void
    {
        $this->needsModule('Calendar');
        $this->needsModule('Dashboard');
        $org = $this->makeOrganization('Kilima Retail');

        $owner = $this->tree($this->asUserIn($this->makeUserIn($org, 'owner'), $org));
        $viewer = $this->tree($this->asUserIn($this->makeUserIn($org, 'viewer'), $org));

        $visible = fn (array $tree) => collect($tree)->flatMap(fn ($n) => $n['children'] ?: [$n])->where('visible', true)->pluck('title')->all();

        $this->assertContains('Users', $visible($owner));
        // Menu Management is a platform tool, hidden from every organization role.
        $this->assertNotContains('Menu Management', $visible($owner));
        $this->assertFalse($this->find($owner, 'Menu Management')['visible']);
        $this->assertContains('Reports', $visible($owner));

        // Viewer: Reports, Notifications, Requests (prototype ROLES), plus what a product's modules give it.
        $this->assertEqualsCanonicalizing([__('menus.Dashboard'), 'Calendar', 'Reports', 'Notifications', 'Inbox'], array_values(array_diff($visible($viewer), $this->productTitles())));
        $this->assertFalse($this->find($viewer, 'Users and access')['visible']);
        $this->assertFalse($this->find($viewer, 'Configuration')['visible']);
        $this->assertTrue($this->find($viewer, 'Approvals')['visible']);
    }

    public function test_hidden_leaves_are_still_returned_with_their_permission_for_the_no_access_page(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $tree = $this->tree($this->asUserIn($this->makeUserIn($org, 'viewer'), $org));

        $roles = $this->find($tree, 'Roles');
        $this->assertFalse($roles['visible']);
        $this->assertSame('roles', $roles['route']);
        $this->assertSame('Roles.list', $roles['permission']);
        $this->assertSame('Can list Roles', $roles['permission_title']);
    }

    public function test_a_parent_shows_when_any_one_child_shows(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $rolesOnly = $this->makeCustomRole($org, 'Roles only', ['Roles.list']);
        $user = $this->makeUserIn($org, 'viewer', [$rolesOnly]);

        $tree = $this->tree($this->asUserIn($user, $org));

        $access = $this->find($tree, 'Users and access'); // the parent, with Users, Roles and Permissions inside
        $this->assertTrue($access['visible']);
        $this->assertSame([false, true, false], array_column($access['children'], 'visible')); // only Roles shows
    }

    public function test_an_inactive_menu_is_not_returned_and_an_emptied_parent_is_hidden(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $headers = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);

        MenusModel::where('title', 'Calendar')->update(['is_active' => false]);
        MenusModel::whereIn('title', ['Inbox', 'Delegations'])->update(['is_active' => false]);

        $tree = $this->tree($headers);

        $this->assertNull($this->find($tree, 'Calendar'));
        $approvals = $this->find($tree, 'Approvals');
        $this->assertSame([], $approvals['children']);
        $this->assertFalse($approvals['visible'], 'a parent with no active child is hidden');

        MenusModel::where('title', 'Approvals')->update(['is_active' => false]);
        $this->assertNull($this->find($this->tree($headers), 'Approvals'));
    }

    public function test_visibility_follows_the_organization_of_the_request(): void
    {
        $orgA = $this->makeOrganization('Kilima Retail');
        $orgB = $this->makeOrganization('Pwani Agro Dealers');
        $user = $this->makeUserIn($orgA, 'owner');
        // The same user is only a viewer in B.
        UserLocationsModel::create([
            'user_id' => $user->id, 'location_id' => $orgB->id, 'role_id' => MainRoles::idFor('viewer'),
            'is_primary' => true, 'roles' => [], 'created_by_id' => 1,
        ]);
        $token = $user->createToken('t')->plainTextToken;

        $inA = $this->tree($this->asUserIn($user, $orgA, $token));
        $inB = $this->tree($this->asUserIn($user, $orgB, $token));

        $this->assertTrue($this->find($inA, 'Users and access')['visible']);
        $this->assertFalse($this->find($inB, 'Users and access')['visible']);
    }

    public function test_it_needs_a_signed_in_user(): void
    {
        $this->getJson('/api/menus/mine')->assertUnauthorized();
    }

    public function test_the_menu_speaks_the_users_language_and_keeps_a_title_an_admin_typed(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $headers = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);
        MenusModel::where('title', 'Roles')->update(['title' => 'Our roles']);

        $tree = $this->tree($headers + ['Accept-Language' => 'sw']);

        $this->assertNotNull($this->find($tree, 'Watumiaji'));
        $this->assertNull($this->find($tree, 'Users'));
        $this->assertNotNull($this->find($tree, 'Our roles'));
    }
}
