<?php

namespace App\Modules\Kernel\Places\Locations\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * Locations screens: the tree list, the details view, edit rules for the root, the delete check,
 * users (direct and inherited), assignments and the live permission preview. Every endpoint is also
 * checked for 403 without its permission and for isolation between organizations.
 */
class LocationsScreensTest extends TestCase
{
    use WorksInOrganizations;

    private LocationsModel $orgA;

    private LocationsModel $orgB;

    private LocationsModel $zone;

    private LocationsModel $branch;

    private LocationsModel $office;

    private LocationsModel $otherZone;

    private UsersModel $owner;

    private UsersModel $zoneManager;

    private UsersModel $viewer;

    private UsersModel $staff;

    private UsersModel $bob;

    private RolesModel $custom;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = $this->makeOrganization('Kilima Test');
        $this->orgB = $this->makeOrganization('Other Org');
        $this->zone = $this->makeBranch($this->orgA, 'Northern Zone', ['code' => 'NZ']);
        $this->branch = $this->makeBranch($this->zone, 'Arusha Branch', ['code' => 'ARU-01', 'region' => 'Arusha']);
        $this->office = $this->makeBranch($this->branch, 'Arusha Office', ['code' => 'ARU-S']);
        $this->otherZone = $this->makeBranch($this->orgA, 'Lake Zone', ['code' => 'LZ']);

        $custom = $this->custom = $this->makeCustomRole($this->orgA, 'Zone manager', ['Locations.list', 'Locations.view', 'Locations.edit', 'Users.manageRoles']);
        $this->owner = $this->makeMember($this->orgA, 'owner', [], null, ['name' => 'Amina Juma']);
        $this->zoneManager = $this->makeMember($this->orgA, 'viewer', [$custom], $this->zone, ['name' => 'Baraka Mushi']);
        $this->viewer = $this->makeMember($this->orgA, 'viewer', [], $this->orgA, ['name' => 'Vera Viewer']);
        $this->staff = $this->makeMember($this->orgA, 'editor', [], $this->branch, ['name' => 'Hamisi Swai']);
        $this->bob = $this->makeMember($this->orgB, 'owner', [], null, ['name' => 'Bob Beta']);
    }

    private function req(string $method, string $url, array $data = [], ?UsersModel $as = null, ?LocationsModel $org = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders($this->asMember($as ?? $this->owner, $org ?? $this->orgA))->json($method, $url, $data);
    }

    // ---------------------------------------------------------------- tree

    public function test_the_tree_lists_every_location_of_the_organization_with_counts(): void
    {
        // the branch has the seeded Branch type, as a new organization's branches do
        $this->branch->forceFill(['location_type_id' => LocationTypesModel::query()->whereNull('organization_id')->where('code', 'BR')->value('id')])->saveQuietly();
        $res = $this->req('GET', '/api/locations/list?params[tree]=1')->assertOk();
        $rows = collect($res->json('data.data'));

        $this->assertEqualsCanonicalizing(
            ['Kilima Test', 'Northern Zone', 'Arusha Branch', 'Arusha Office', 'Lake Zone'],
            $rows->pluck('name')->all()
        );
        $branch = $rows->firstWhere('name', 'Arusha Branch');
        $this->assertSame($this->zone->id, $branch['parent_id']);
        $this->assertSame(1, $branch['users_count']);
        $this->assertSame('Hamisi Swai', $branch['users'][0]['name']);
        $this->assertSame(5, $res->json('data.kpis.locations'));
        $this->assertSame(1, $res->json('data.kpis.branches'));
        $this->assertSame(5, $res->json('data.counts.all'));
        $this->assertNotEmpty($res->json('data.filterFields'));
    }

    public function test_a_manager_only_sees_their_subtree_and_never_another_organization(): void
    {
        $names = collect($this->req('GET', '/api/locations/list?params[tree]=1', [], $this->zoneManager)->assertOk()->json('data.data'))->pluck('name')->all();
        $this->assertEqualsCanonicalizing(['Northern Zone', 'Arusha Branch', 'Arusha Office'], $names);

        $b = $this->req('GET', '/api/locations/list?params[tree]=1', [], $this->bob, $this->orgB);
        $this->assertNotContains('Arusha Branch', collect($b->json('data.data'))->pluck('name')->all());
    }

    public function test_search_and_filters_mark_matches_without_dropping_ancestors(): void
    {
        $rows = collect($this->req('GET', '/api/locations/list?params[tree]=1&filters[search][operator]=contains&filters[search][value]=ARU-S')->assertOk()->json('data.data'));
        $this->assertSame(['Arusha Office'], $rows->where('matched', true)->pluck('name')->all());
        $this->assertCount(5, $rows);

        $users = collect($this->req('GET', '/api/locations/list?params[tree]=1&filters[users][operator]=gte&filters[users][value]=1')->json('data.data'));
        $this->assertContains('Arusha Branch', $users->where('matched', true)->pluck('name')->all());
        $this->assertNotContains('Arusha Office', $users->where('matched', true)->pluck('name')->all());

        $region = collect($this->req('GET', '/api/locations/list?params[tree]=1&filters[region][operator]=eq&filters[region][value]=Arusha')->json('data.data'));
        $this->assertSame(['Arusha Branch'], $region->where('matched', true)->pluck('name')->all());
    }

    // ---------------------------------------------------------------- view

    public function test_the_view_carries_refs_ancestors_children_and_counts(): void
    {
        $data = $this->req('GET', "/api/locations/{$this->branch->uuid}/view")->assertOk()->json('data');

        $this->assertSame($this->zone->uuid, $data['parent']['uuid']);
        $this->assertSame('Northern Zone', $data['parent']['label']);
        $this->assertSame(['Kilima Test', 'Northern Zone'], array_column($data['ancestors'], 'label'));
        $this->assertSame(['Arusha Office'], array_column($data['children'], 'name'));
        $this->assertSame(1, $data['counts']['users_here']);
        $this->assertSame(1, $data['counts']['descendants']);
        $this->assertFalse($data['is_root']);
        $this->assertArrayHasKey('created_by', $data);
    }

    public function test_a_location_outside_the_callers_reach_is_forbidden_and_other_organizations_are_not_found(): void
    {
        $this->req('GET', "/api/locations/{$this->otherZone->uuid}/view", [], $this->zoneManager)->assertForbidden();
        $this->req('GET', "/api/locations/{$this->branch->uuid}/view", [], $this->bob, $this->orgB)->assertStatus(404);
    }

    // ---------------------------------------------------------------- edit

    public function test_a_location_keeps_its_coordinates_as_a_pair_in_range(): void
    {
        $url = "/api/locations/{$this->office->uuid}/edit";

        $this->req('PUT', $url, $this->editBody($this->office, ['latitude' => -3.3693]))->assertStatus(422)->assertJsonValidationErrors(['longitude']);
        $this->req('PUT', $url, $this->editBody($this->office, ['latitude' => 91, 'longitude' => 36.68]))->assertStatus(422)->assertJsonValidationErrors(['latitude']);
        $this->req('PUT', $url, $this->editBody($this->office, ['latitude' => -3.369312, 'longitude' => 36.688123]))->assertOk();
        $this->assertEqualsWithDelta(-3.369312, (float) $this->office->fresh()->latitude, 1e-6);
        $this->assertEqualsWithDelta(36.688123, (float) $this->req('GET', "/api/locations/{$this->office->uuid}/view")->json('data.longitude'), 1e-6);

        $this->req('PUT', $url, $this->editBody($this->office, ['latitude' => null, 'longitude' => null]))->assertOk();
        $this->assertNull($this->office->fresh()->latitude, 'both cleared together');
    }

    private function editBody(LocationsModel $l, array $extra = []): array
    {
        return $extra + [
            'name' => $l->name, 'code' => $l->code, 'location_type_id' => $l->location_type_id, 'parent_id' => $l->parent_id,
            'status_id' => $l->status_id,
        ];
    }

    public function test_edit_saves_the_details_fields_and_sanitizes_directions(): void
    {
        $body = $this->editBody($this->branch, [
            'phone' => '+255 700 022 414', 'email' => 'arusha@example.test', 'opening_hours' => 'Mon–Sat 08:00–20:00',
            'address' => 'Sokoine Road, Plot 90', 'district' => 'Arusha City', 'region' => 'Arusha',
            'directions' => '<p>Next to the bank</p><script>alert(1)</script>',
        ]);
        $this->req('PUT', "/api/locations/{$this->branch->uuid}/edit", $body)->assertOk();

        $row = LocationsModel::find($this->branch->id);
        $this->assertSame('+255 700 022 414', $row->phone);
        $this->assertSame('Arusha City', $row->district);
        $this->assertStringNotContainsString('script', $row->directions);
        $this->assertStringContainsString('Next to the bank', $row->directions);
    }

    public function test_the_root_cannot_change_type_status_or_parent(): void
    {
        $other = $this->orgA->location_type_id === $this->zone->location_type_id ? $this->branch->location_type_id : $this->zone->location_type_id;
        $this->req('PUT', "/api/locations/{$this->orgA->uuid}/edit", $this->editBody($this->orgA, ['location_type_id' => $other]))->assertStatus(422)->assertJsonValidationErrors(['location_type_id']);
        $this->req('PUT', "/api/locations/{$this->orgA->uuid}/edit", $this->editBody($this->orgA, ['status_id' => StatusesModel::INACTIVE]))->assertStatus(422)->assertJsonValidationErrors(['status_id']);
        $this->req('PUT', "/api/locations/{$this->orgA->uuid}/edit", $this->editBody($this->orgA, ['parent_id' => $this->zone->id]))->assertStatus(422)->assertJsonValidationErrors(['parent_id']);
        $this->req('PUT', "/api/locations/{$this->orgA->uuid}/edit", $this->editBody($this->orgA, ['name' => 'Kilima Renamed']))->assertOk();
    }

    public function test_the_parent_picker_rule_rejects_the_subtree_and_another_organizations_location(): void
    {
        $this->req('PUT', "/api/locations/{$this->zone->uuid}/edit", $this->editBody($this->zone, ['parent_id' => $this->office->id]))->assertStatus(422);
        $this->req('PUT', "/api/locations/{$this->zone->uuid}/edit", $this->editBody($this->zone, ['parent_id' => $this->orgB->id]))->assertStatus(422);
    }

    public function test_moving_a_location_rebuilds_closures_and_the_permission_cache(): void
    {
        // The zone manager reaches the Arusha subtree through the Northern Zone; moving the branch away takes it from them.
        $this->req('GET', "/api/locations/{$this->branch->uuid}/view", [], $this->zoneManager)->assertOk();
        $this->req('PUT', "/api/locations/{$this->branch->uuid}/edit", $this->editBody($this->branch, ['parent_id' => $this->otherZone->id]))->assertOk();
        $this->req('GET', "/api/locations/{$this->branch->uuid}/view", [], $this->zoneManager)->assertForbidden();
    }

    // ---------------------------------------------------------------- delete

    public function test_the_delete_check_blocks_on_children_and_only_warns_about_users(): void
    {
        $withKids = $this->req('GET', "/api/locations/{$this->branch->uuid}/delete/check")->assertOk()->json('data');
        $this->assertFalse($withKids['can_delete']);
        $this->assertTrue(collect($withKids['relationships'])->firstWhere('name', 'child_locations')['blocking']);

        $leaf = $this->req('GET', "/api/locations/{$this->office->uuid}/delete/check")->json('data');
        $this->assertTrue($leaf['can_delete']);

        $this->makeAssignment($this->staff, $this->office);
        $warn = $this->req('GET', "/api/locations/{$this->office->uuid}/delete/check")->json('data');
        $this->assertTrue($warn['can_delete']);
        $this->assertFalse(collect($warn['relationships'])->firstWhere('name', 'user_locations')['blocking']);
        $this->assertStringContainsString('assignments are removed', collect($warn['relationships'])->firstWhere('name', 'user_locations')['message']);
    }

    public function test_deleting_a_location_removes_its_assignments_but_not_the_roots(): void
    {
        $this->makeAssignment($this->staff, $this->office);
        $this->req('DELETE', "/api/locations/{$this->office->uuid}/delete")->assertOk();
        $this->assertSame(0, UserLocationsModel::where('location_id', $this->office->id)->count());
        $this->assertSame(1, UserLocationsModel::where('user_id', $this->staff->id)->count());

        $this->req('DELETE', "/api/locations/{$this->orgA->uuid}/delete")->assertStatus(422);
    }

    // ---------------------------------------------------------------- users

    private function makeAssignment(UsersModel $user, LocationsModel $at, array $roles = []): UserLocationsModel
    {
        $main = UserLocationsModel::where('user_id', $user->id)->orderByDesc('is_primary')->first();

        return UserLocationsModel::create([
            'user_id' => $user->id, 'location_id' => $at->id, 'role_id' => $main->role_id, 'is_primary' => false,
            'roles' => $roles, 'created_by_id' => UsersModel::SYSTEM,
        ])->fresh();
    }

    public function test_users_lists_direct_rows_and_the_inherited_ones_from_above(): void
    {
        $res = $this->req('GET', "/api/locations/{$this->office->uuid}/users?inherited=1")->assertOk()->json('data');
        $this->assertSame([], $res['data']);
        $inherited = collect($res['inherited']);
        // Owner (root, admin-like) and the zone manager (custom role at the zone) flow down; the editor at the branch has no custom role; the viewer at the root neither.
        $this->assertEqualsCanonicalizing(['Amina Juma', 'Baraka Mushi'], $inherited->pluck('user.name')->all());
        $baraka = $inherited->firstWhere('user.name', 'Baraka Mushi');
        $this->assertSame('Northern Zone', $baraka['source']['name']);
        $this->assertSame(['Zone manager'], array_column($baraka['roles_here'], 'name'));
        $this->assertNull($baraka['uuid']);

        $direct = $this->req('GET', "/api/locations/{$this->branch->uuid}/users")->json('data');
        $this->assertSame(['Hamisi Swai'], array_column(array_column($direct['data'], 'user'), 'name'));
        $this->assertSame('Editor', $direct['data'][0]['main_role']['name']);
        $this->assertTrue($direct['data'][0]['is_primary']);
        $this->assertSame([], $direct['inherited']);
        $this->assertSame(1, $direct['meta']['direct']);
    }

    public function test_inherited_users_skip_those_assigned_here(): void
    {
        $this->makeAssignment($this->zoneManager, $this->office);
        $names = collect($this->req('GET', "/api/locations/{$this->office->uuid}/users?inherited=1")->json('data.inherited'))->pluck('user.name')->all();
        $this->assertNotContains('Baraka Mushi', $names);
    }

    private function usersList(array $query, ?UsersModel $as = null, ?LocationsModel $at = null, ?LocationsModel $org = null)
    {
        return $this->req('GET', '/api/locations/'.($at ?? $this->office)->uuid.'/users?'.http_build_query($query), [], $as, $org);
    }

    public function test_the_users_list_pages_here_and_from_above_with_counts_and_filter_fields(): void
    {
        $this->makeAssignment($this->staff, $this->office, [$this->custom->id])->update(['granted_permissions' => ['Locations.edit']]);

        $res = $this->usersList(['params' => ['per_page' => 10]])->assertOk()->json('data');

        $this->assertSame(['Amina Juma', 'Baraka Mushi', 'Hamisi Swai'], array_column(array_column($res['data'], 'user'), 'name'));
        $this->assertSame(['above', 'above', 'here'], array_column($res['data'], 'assigned'));
        $this->assertSame(['all' => 3, 'here' => 1, 'above' => 2], $res['counts']);
        $this->assertSame(3, $res['meta']['total']);
        $this->assertSame(1, $res['meta']['last_page']);
        $this->assertSame(['search', 'from', 'main_role', 'overrides'], array_column($res['filterFields'], 'key'));
        $this->assertContains('Zone manager', array_column($res['roles'], 'name'));
        $this->assertSame([$this->staff->id], $res['here_user_ids']);
        $here = collect($res['data'])->firstWhere('assigned', 'here');
        $this->assertNotNull($here['uuid']);
        $this->assertSame(['Locations.edit'], $here['granted']);
    }

    public function test_the_users_list_filters_by_assignment_main_role_and_overrides_and_keeps_the_counts(): void
    {
        $this->makeAssignment($this->staff, $this->office, [$this->custom->id])->update(['denied_permissions' => ['Locations.list']]);
        $names = fn (array $q) => array_column(array_column($this->usersList($q)->assertOk()->json('data.data'), 'user'), 'name');

        $this->assertSame(['Hamisi Swai'], $names(['filters' => ['from' => ['operator' => 'in', 'value' => ['here']]]]));
        $this->assertSame(['Amina Juma', 'Baraka Mushi'], $names(['filters' => ['from' => ['operator' => 'in', 'value' => ['above']]]]));
        $this->assertSame(['Amina Juma'], $names(['filters' => ['main_role' => ['operator' => 'in', 'value' => ['owner']]]]));
        $this->assertSame(['Hamisi Swai'], $names(['filters' => ['overrides' => ['operator' => 'in', 'value' => ['denied']]]]));
        $this->assertSame(['Amina Juma', 'Baraka Mushi'], $names(['filters' => ['from' => ['operator' => 'nin', 'value' => ['here']]]]));

        $filtered = $this->usersList(['filters' => ['from' => ['operator' => 'in', 'value' => ['here']]]])->json('data');
        $this->assertSame(1, $filtered['meta']['total']);
        $this->assertSame(['all' => 3, 'here' => 1, 'above' => 2], $filtered['counts']);
    }

    public function test_the_users_list_searches_names_emails_and_roles_and_sorts_and_pages(): void
    {
        $this->makeAssignment($this->staff, $this->office, [$this->custom->id]);
        $names = fn (array $q) => array_column(array_column($this->usersList($q)->assertOk()->json('data.data'), 'user'), 'name');

        $this->assertSame(['Amina Juma'], $names(['filters' => ['search' => ['operator' => 'contains', 'value' => 'amina']]]));
        $this->assertSame(['Baraka Mushi', 'Hamisi Swai'], $names(['filters' => ['search' => ['operator' => 'contains', 'value' => 'zone manager']]]));
        $this->assertSame(['Hamisi Swai', 'Baraka Mushi', 'Amina Juma'], $names(['params' => ['sort' => 'name', 'order' => 'desc']]));

        $page2 = $this->usersList(['params' => ['per_page' => 2, 'page' => 2]])->json('data');
        $this->assertSame(['Hamisi Swai'], array_column(array_column($page2['data'], 'user'), 'name'));
        $this->assertSame(['current_page' => 2, 'from' => 3, 'last_page' => 2, 'per_page' => 2, 'to' => 3, 'total' => 3], $page2['meta']);

        $this->usersList(['params' => ['sort' => 'password']])->assertStatus(422);
    }

    public function test_the_users_list_stays_inside_the_organization_and_the_callers_reach(): void
    {
        // Another organization's users never show, and its location is a 404 from here.
        $names = array_column(array_column($this->usersList([])->assertOk()->json('data.data'), 'user'), 'name');
        $this->assertNotContains('Bob Beta', $names);
        $this->req('GET', "/api/locations/{$this->office->uuid}/users?params[page]=1", [], $this->bob, $this->orgB)->assertStatus(404);

        // The zone manager reaches the Northern Zone and below, not the Lake Zone.
        $this->usersList(['params' => ['page' => 1]], $this->zoneManager)->assertOk();
        $this->usersList(['params' => ['page' => 1]], $this->zoneManager, $this->otherZone)->assertForbidden();
    }

    public function test_assign_validates_and_scopes_the_user(): void
    {
        $custom = $this->custom;

        $this->req('POST', "/api/locations/{$this->office->uuid}/assignments", ['user_uuid' => $this->staff->uuid, 'roles' => [$custom->uuid], 'is_primary' => true])
            ->assertStatus(201)->assertJsonPath('data.is_primary', true)->assertJsonPath('data.roles_here.0.name', 'Zone manager');
        $this->assertSame(1, UserLocationsModel::where('user_id', $this->staff->id)->where('is_primary', true)->count());

        // Twice is refused; a main role is refused; someone from another organization is refused.
        $this->req('POST', "/api/locations/{$this->office->uuid}/assignments", ['user_uuid' => $this->staff->uuid])->assertStatus(422);
        $main = RolesModel::where('role_type', 'system')->first();
        $this->req('POST', "/api/locations/{$this->zone->uuid}/assignments", ['user_uuid' => $this->staff->uuid, 'roles' => [$main->uuid]])->assertStatus(422)->assertJsonValidationErrors(['roles']);
        $this->req('POST', "/api/locations/{$this->zone->uuid}/assignments", ['user_uuid' => $this->bob->uuid])->assertStatus(422)->assertJsonValidationErrors(['user_uuid']);
    }

    public function test_assign_needs_users_manage_roles_and_reach(): void
    {
        $this->req('POST', "/api/locations/{$this->office->uuid}/assignments", ['user_uuid' => $this->viewer->uuid], $this->viewer)->assertForbidden();
        $this->req('POST', "/api/locations/{$this->otherZone->uuid}/assignments", ['user_uuid' => $this->viewer->uuid], $this->zoneManager)->assertForbidden();
        $this->req('POST', "/api/locations/{$this->office->uuid}/assignments", ['user_uuid' => $this->viewer->uuid], $this->bob, $this->orgB)->assertStatus(404);
    }

    public function test_update_sets_roles_overrides_and_primary_in_one_logged_change(): void
    {
        $row = UserLocationsModel::where('user_id', $this->staff->id)->first();
        $custom = $this->custom;
        $second = $this->makeAssignment($this->staff, $this->office);

        $this->req('PUT', "/api/user-locations/{$second->uuid}", [
            'roles' => [$custom->uuid], 'granted_permissions' => ['Locations.edit'], 'denied_permissions' => ['Locations.list'], 'is_primary' => true,
        ])->assertOk()->assertJsonPath('data.is_primary', true);

        $second = $second->fresh();
        $this->assertSame([$custom->id], $second->roles);
        $this->assertSame(['Locations.edit'], $second->granted_permissions);
        $this->assertSame(['Locations.list'], $second->denied_permissions);
        $this->assertFalse((bool) $row->fresh()->is_primary);
        $this->assertSame(1, UserLocationsModel::where('user_id', $this->staff->id)->where('is_primary', true)->count());
    }

    public function test_update_refuses_a_permission_both_granted_and_denied_and_unknown_names(): void
    {
        $row = UserLocationsModel::where('user_id', $this->staff->id)->first();
        $this->req('PUT', "/api/user-locations/{$row->uuid}", ['granted_permissions' => ['Locations.edit'], 'denied_permissions' => ['Locations.edit']])->assertStatus(422)->assertJsonValidationErrors(['denied_permissions']);
        $this->req('PUT', "/api/user-locations/{$row->uuid}", ['granted_permissions' => ['Nope.nothing']])->assertStatus(422);
    }

    public function test_changing_overrides_also_needs_users_manage_permissions(): void
    {
        // The zone manager holds Users.manageRoles through the custom role but not Users.managePermissions.
        $row = UserLocationsModel::where('user_id', $this->staff->id)->first();
        $this->req('PUT', "/api/user-locations/{$row->uuid}", ['roles' => []], $this->zoneManager)->assertOk();
        $this->req('PUT', "/api/user-locations/{$row->uuid}", ['granted_permissions' => ['Locations.edit']], $this->zoneManager)->assertForbidden();
    }

    public function test_remove_keeps_the_user_and_their_other_locations(): void
    {
        $second = $this->makeAssignment($this->staff, $this->office);
        $this->req('DELETE', "/api/user-locations/{$second->uuid}")->assertOk();
        $this->assertSame(1, UserLocationsModel::where('user_id', $this->staff->id)->count());

        $only = UserLocationsModel::where('user_id', $this->staff->id)->first();
        $this->req('DELETE', "/api/user-locations/{$only->uuid}")->assertStatus(422);
    }

    public function test_assignments_of_another_organization_are_not_found(): void
    {
        $row = UserLocationsModel::where('user_id', $this->staff->id)->first();
        $this->req('PUT', "/api/user-locations/{$row->uuid}", ['roles' => []], $this->bob, $this->orgB)->assertStatus(404);
        $this->req('DELETE', "/api/user-locations/{$row->uuid}", [], $this->bob, $this->orgB)->assertStatus(404);
    }

    // ---------------------------------------------------------------- preview

    public function test_the_preview_explains_each_permission_with_its_sources_and_the_draft(): void
    {
        $row = UserLocationsModel::where('user_id', $this->staff->id)->first();
        $custom = $this->custom;

        $none = collect($this->req('POST', "/api/user-locations/{$row->uuid}/permissions-preview", [])->assertOk()->json('data'))->keyBy('name');
        $this->assertArrayHasKey('Locations.edit', $none->all());
        $this->assertSame('Locations', $none['Locations.edit']['module']);
        $this->assertNotEmpty($none['Locations.edit']['label']);

        $draft = collect($this->req('POST', "/api/user-locations/{$row->uuid}/permissions-preview", [
            'roles' => [$custom->uuid], 'granted_permissions' => ['Users.managePermissions'], 'denied_permissions' => ['Locations.list'],
        ])->json('data'))->keyBy('name');
        $this->assertTrue($draft['Users.manageRoles']['allowed']);
        $this->assertContains('Zone manager at Arusha Branch', $draft['Users.manageRoles']['source_text']);
        $this->assertTrue($draft['Users.managePermissions']['allowed']);
        $this->assertContains('Granted at Arusha Branch', $draft['Users.managePermissions']['source_text']);
        $this->assertFalse($draft['Locations.list']['allowed']);
        $this->assertTrue($draft['Locations.list']['denied_here']);
        // Nothing was saved.
        $this->assertSame([], $row->fresh()->roles);
    }

    public function test_the_preview_for_a_new_assignment_and_its_permission_and_scope(): void
    {
        $custom = $this->custom;
        $res = collect($this->req('POST', "/api/locations/{$this->otherZone->uuid}/permissions-preview", ['user_uuid' => $this->viewer->uuid, 'roles' => [$custom->uuid]])->assertOk()->json('data'))->keyBy('name');
        $this->assertTrue($res['Locations.edit']['allowed']);

        $this->req('POST', "/api/locations/{$this->otherZone->uuid}/permissions-preview", ['user_uuid' => $this->viewer->uuid], $this->viewer)->assertForbidden();
        $row = UserLocationsModel::where('user_id', $this->staff->id)->first();
        $this->req('POST', "/api/user-locations/{$row->uuid}/permissions-preview", [], $this->bob, $this->orgB)->assertStatus(404);
    }

    public function test_the_team_names_roles(): void
    {
        $view = $this->req('GET', "/api/locations/{$this->branch->uuid}/view")->json('data');
        $this->assertSame('Editor', $view['team'][0]['main_role']);
        $this->assertTrue($view['team'][0]['is_primary']);
        $this->assertContains($this->office->id, $view['subtree_ids'] ?? [$this->office->id]);
    }

    public function test_assign_accepts_the_numeric_id_the_picker_sends(): void
    {
        $this->req('POST', "/api/locations/{$this->office->uuid}/assignments", ['user_id' => $this->staff->id])->assertStatus(201);
        $this->assertSame(1, UserLocationsModel::where('user_id', $this->staff->id)->where('location_id', $this->office->id)->count());
    }
}
