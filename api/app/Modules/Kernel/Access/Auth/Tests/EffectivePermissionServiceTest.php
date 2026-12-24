<?php

namespace App\Modules\Kernel\Access\Auth\Tests;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\Locations\Services\LocationContextService;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\DB;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * at a location L a user holds (main role + custom roles + granted permissions of every
 * assignment at L or above) minus the denied permissions of those same rows; organization-wide is
 * the union over their assignments. One cached service answers for the gate and the profile.
 */
class EffectivePermissionServiceTest extends TestCase
{
    use WorksInOrganizations;

    private LocationsModel $org;

    private LocationsModel $zone;

    private LocationsModel $otherZone;

    private LocationsModel $branch;

    private EffectivePermissionService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = $this->makeOrganization('Kilima Retail');
        $this->zone = $this->makeBranch($this->org, 'Northern Zone');
        $this->otherZone = $this->makeBranch($this->org, 'Southern Zone');
        $this->branch = $this->makeBranch($this->zone, 'Arusha Branch');
        $this->service = EffectivePermissionService::instance();
    }

    private function assign(UsersModel $user, LocationsModel $location, array $attributes = []): UserLocationsModel
    {
        return UserLocationsModel::create($attributes + [
            'user_id' => $user->id, 'location_id' => $location->id, 'role_id' => MainRoles::idFor('viewer'),
            'is_primary' => false, 'roles' => [], 'granted_permissions' => [], 'denied_permissions' => [],
            'created_by_id' => UsersModel::SYSTEM,
        ]);
    }

    private function has(array $names, string $permission): bool
    {
        return in_array($permission, $names, true);
    }

    public function test_the_main_role_applies_at_and_below_the_assigned_location(): void
    {
        $member = $this->makeMember($this->org, 'viewer', [], $this->zone);

        $this->assertTrue($this->has($this->service->at($member, $this->zone->id), 'Notifications.list'));
        $this->assertTrue($this->has($this->service->at($member, $this->branch->id), 'Notifications.list'));
        $this->assertSame([], $this->service->at($member, $this->otherZone->id), 'no assignment at or above: nothing');
        $this->assertFalse($this->has($this->service->at($member, $this->branch->id), 'Users.create'));
    }

    public function test_a_grant_at_an_ancestor_applies_below_but_not_to_siblings(): void
    {
        $member = $this->makeMember($this->org, 'viewer', [], $this->zone);
        $row = UserLocationsModel::where('user_id', $member->id)->first();
        $row->update(['granted_permissions' => ['Users.create']]);

        $this->assertTrue($this->has($this->service->at($member, $this->branch->id), 'Users.create'));
        $this->assertTrue($this->has($this->service->at($member, $this->zone->id), 'Users.create'));
        $this->assertSame([], $this->service->at($member, $this->otherZone->id));
    }

    public function test_a_custom_role_at_a_zone_applies_to_its_branch(): void
    {
        $zoneManager = $this->makeCustomRole($this->org, 'Zone manager', ['Users.create']);
        $member = $this->makeMember($this->org, 'viewer');
        $this->assign($member, $this->zone, ['roles' => [$zoneManager->id]]);

        $this->assertTrue($this->has($this->service->at($member, $this->branch->id), 'Users.create'));
        $this->assertFalse($this->has($this->service->at($member, $this->otherZone->id), 'Users.create'), 'a sibling zone does not get the custom role of another zone');
    }

    public function test_a_deny_at_an_ancestor_beats_a_grant_and_a_custom_role_below(): void
    {
        $zoneManager = $this->makeCustomRole($this->org, 'Zone manager', ['Users.create']);
        $member = $this->makeMember($this->org, 'viewer', [], $this->zone);
        UserLocationsModel::where('user_id', $member->id)->update(['denied_permissions' => ['Users.create', 'Notifications.list']]);
        $this->assign($member, $this->branch, ['roles' => [$zoneManager->id], 'granted_permissions' => ['Users.create']]);

        $names = $this->service->at($member, $this->branch->id);
        $this->assertFalse($this->has($names, 'Users.create'), 'deny at the zone wins over the grant and the role below');
        $this->assertFalse($this->has($names, 'Notifications.list'), 'deny also removes what the main role gives');
    }

    public function test_a_deny_below_does_not_reach_the_ancestor(): void
    {
        $member = $this->makeMember($this->org, 'viewer', [], $this->zone);
        $this->assign($member, $this->branch, ['denied_permissions' => ['Notifications.list']]);

        $this->assertTrue($this->has($this->service->at($member, $this->zone->id), 'Notifications.list'));
        $this->assertFalse($this->has($this->service->at($member, $this->branch->id), 'Notifications.list'));
    }

    public function test_an_inactive_role_grants_nothing_but_direct_grants_stay(): void
    {
        $role = $this->makeCustomRole($this->org, 'Dormant', ['Users.create']);
        $member = $this->makeMember($this->org, 'viewer', [$role]);
        UserLocationsModel::where('user_id', $member->id)->first()->update(['granted_permissions' => ['Users.edit']]);

        $this->assertTrue($this->has($this->service->at($member, $this->org->id), 'Users.create'));

        $role->update(['status_id' => StatusesModel::INACTIVE]);

        $names = $this->service->at($member, $this->org->id);
        $this->assertFalse($this->has($names, 'Users.create'));
        $this->assertTrue($this->has($names, 'Users.edit'));
    }

    public function test_org_wide_is_the_union_over_every_assigned_location(): void
    {
        $north = $this->makeCustomRole($this->org, 'North', ['Users.create']);
        $south = $this->makeCustomRole($this->org, 'South', ['Users.edit']);
        $member = $this->makeMember($this->org, 'viewer', [$north], $this->zone);
        $this->assign($member, $this->otherZone, ['roles' => [$south->id]]);

        $orgWide = $this->service->orgWide($member, $this->org->id);

        $this->assertTrue($this->has($orgWide, 'Users.create'));
        $this->assertTrue($this->has($orgWide, 'Users.edit'));
        $this->assertTrue($this->has($orgWide, 'Notifications.list'));
        $this->assertFalse($this->has($this->service->at($member, $this->zone->id), 'Users.edit'));
    }

    public function test_a_deny_on_one_branch_does_not_remove_it_org_wide_when_another_assignment_holds_it(): void
    {
        $member = $this->makeMember($this->org, 'viewer', [], $this->org);
        $this->assign($member, $this->branch, ['denied_permissions' => ['Notifications.list']]);

        $this->assertFalse($this->has($this->service->at($member, $this->branch->id), 'Notifications.list'));
        $this->assertTrue($this->has($this->service->orgWide($member, $this->org->id), 'Notifications.list'));
    }

    public function test_organizations_are_isolated(): void
    {
        $other = $this->makeOrganization('Pwani Agro Dealers');
        $otherBranch = $this->makeBranch($other, 'Tanga');
        $member = $this->makeMember($this->org, 'owner');

        $this->assertNotSame([], $this->service->orgWide($member, $this->org->id));
        $this->assertSame([], $this->service->orgWide($member, $other->id));
        $this->assertSame([], $this->service->at($member, $otherBranch->id));
        $this->assertSame([], $this->service->at($member, $this->branch->id, $other->id), 'a location of A asked for while in B');
        $this->assertFalse($this->service->allows($member, 'Notifications.list', $this->branch->id, $other->id));
        $this->assertTrue($this->service->allows($member, 'Notifications.list', $this->branch->id, $this->org->id));
    }

    public function test_the_developer_holds_everything_everywhere_without_an_assignment(): void
    {
        $developer = UsersModel::find(UsersModel::DEVELOPER);
        $all = DB::table('roles')->where('id', RolesModel::DEVELOPER)->value('permissions');
        $all = collect(is_string($all) ? json_decode($all, true) : $all)->unique()->sort()->values()->all();

        // every permission of the developer role, organization-wide and at any location, assigned there or not.
        $this->assertSame($all, collect($this->service->orgWide($developer, $this->org->id))->sort()->values()->all());
        $this->assertSame($all, collect($this->service->at($developer, $this->branch->id))->sort()->values()->all());
        $this->assertTrue($this->service->allows($developer, 'Notifications.list', null, $this->org->id));
        $this->assertTrue($this->service->allows($developer, 'Users.delete', $this->branch->id, $this->org->id));
        $this->assertSame([], $this->service->at($developer, $this->branch->id, 999999), 'a location asked for under another organization');
        $this->assertSame([['main_role' => 'DEVELOPER']], $this->service->explain($developer, null, $this->org->id)['Users.delete']['sources']);
        $this->assertContains((int) $this->branch->id, app(LocationContextService::class)->getUserAccessibleLocations($developer), 'and reaches every location, so lists are not empty');
    }

    public function test_the_cache_is_busted_by_each_input_change(): void
    {
        $role = $this->makeCustomRole($this->org, 'Zone manager', ['Users.create']);
        $member = $this->makeMember($this->org, 'viewer', [], $this->org);
        $row = UserLocationsModel::where('user_id', $member->id)->first();
        $at = fn () => $this->service->at($member, $this->branch->id);

        $this->assertFalse($this->has($at(), 'Users.create'));

        // 1. an assignment's custom roles
        $row->update(['roles' => [$role->id]]);
        $this->assertTrue($this->has($at(), 'Users.create'));

        // 2. the role's own permissions
        $role->update(['permissions' => ['Users.edit']]);
        $this->assertFalse($this->has($at(), 'Users.create'));
        $this->assertTrue($this->has($at(), 'Users.edit'));

        // 3. the role's status
        $role->update(['status_id' => StatusesModel::INACTIVE]);
        $this->assertFalse($this->has($at(), 'Users.edit'));
        $role->update(['status_id' => StatusesModel::ACTIVE]);
        $this->assertTrue($this->has($at(), 'Users.edit'));

        // 4. grants and denies
        $row->update(['granted_permissions' => ['Users.delete']]);
        $this->assertTrue($this->has($at(), 'Users.delete'));
        $row->update(['denied_permissions' => ['Users.delete', 'Users.edit']]);
        $this->assertFalse($this->has($at(), 'Users.delete'));
        $this->assertFalse($this->has($at(), 'Users.edit'));
        $row->update(['denied_permissions' => []]);

        // 5. a permission renamed
        PermissionsModel::where('name', 'Users.edit')->first()->update(['name' => 'Users.amend']);
        $this->assertTrue($this->has($at(), 'Users.edit'), 'role JSON still lists the old name until it is rewritten');
        PermissionsModel::where('name', 'Users.amend')->first()->update(['name' => 'Users.edit']);

        // 6. location parentage: move the branch under the other zone
        $north = $this->makeMember($this->org, 'viewer', [], $this->zone);
        $atNorth = fn () => $this->service->at($north, $this->branch->id);
        $this->assertNotSame([], $atNorth());
        $this->branch->update(['parent_id' => $this->otherZone->id]);
        $this->assertSame([], $atNorth(), 'the branch left the northern zone');

        // 7. the assignment removed
        $row->delete();
        $this->assertSame([], $at());
    }

    public function test_explain_names_the_sources_and_the_denials(): void
    {
        $zoneManager = $this->makeCustomRole($this->org, 'Zone manager', ['Users.create']);
        $member = $this->makeMember($this->org, 'viewer', [], $this->org);
        $this->assign($member, $this->zone, ['roles' => [$zoneManager->id], 'granted_permissions' => ['Users.edit'], 'denied_permissions' => ['Reports.list']]);

        $explained = $this->service->explain($member, $this->branch->id);

        $this->assertSame(['main_role' => 'Viewer'], $explained['Notifications.list']['sources'][0]);
        $this->assertContains(['custom_role' => 'Zone manager', 'location' => 'Northern Zone'], $explained['Users.create']['sources']);
        $this->assertSame([['granted' => 'Northern Zone']], $explained['Users.edit']['sources']);
        $this->assertTrue($explained['Users.edit']['allowed']);
        $this->assertFalse($explained['Reports.list']['allowed']);
        $this->assertSame([['denied' => 'Northern Zone']], $explained['Reports.list']['denied']);
    }

    public function test_preview_applies_a_hypothetical_change_without_saving_it(): void
    {
        $this->needsModule('Requests');
        $zoneManager = $this->makeCustomRole($this->org, 'Zone manager', ['Users.create']);
        $member = $this->makeMember($this->org, 'viewer', [], $this->zone);
        $row = UserLocationsModel::where('user_id', $member->id)->first();

        $with = $this->service->preview($member, $this->branch->id, ['row' => $row->id, 'roles' => [$zoneManager->id], 'denied_permissions' => ['Notifications.list']]);

        $this->assertTrue($this->has($with, 'Users.create'));
        $this->assertFalse($this->has($with, 'Notifications.list'));
        $this->assertFalse($this->has($this->service->at($member, $this->branch->id), 'Users.create'), 'nothing was saved');
        $this->assertSame([], $row->fresh()->roles);

        // A new row at a location the user is not yet assigned to.
        $newRow = $this->service->preview($member, $this->otherZone->id, ['role_id' => MainRoles::idFor('editor')]);
        $this->assertTrue($this->has($newRow, 'Requests.create'));
    }

    public function test_a_role_preview_unions_a_main_role_with_an_optional_custom_role(): void
    {
        $custom = $this->makeCustomRole($this->org, 'Zone manager', ['Countries.list']);

        $viewer = $this->service->forRolePreview('viewer');
        $withCustom = $this->service->forRolePreview('viewer', $custom->id);

        $this->assertTrue($this->has($viewer, 'Notifications.list'));
        $this->assertFalse($this->has($viewer, 'Countries.list'));
        $this->assertTrue($this->has($withCustom, 'Countries.list'));
        $this->assertFalse($this->has($viewer, 'Users.create'));
    }

    public function test_the_gate_and_the_profile_agree_for_the_same_cases(): void
    {
        $member = $this->makeMember($this->org, 'viewer', [], $this->zone);
        $this->assign($member, $this->branch, ['granted_permissions' => ['Countries.list']]);
        $headers = $this->asMember($member, $this->org);

        $cases = [
            'at the zone' => $this->zone->id,
            'at the branch' => $this->branch->id,
            'at the other zone' => $this->otherZone->id,
            'org-wide' => null,
        ];

        foreach ($cases as $label => $locationId) {
            $this->withoutHeader('X-Location-Id');
            $profile = $this->withHeaders($headers)->getJson('/api/profile'.($locationId ? "?location_id={$locationId}" : ''))->assertOk()->json('data.permissions');
            $gateHeaders = $headers + ($locationId ? ['X-Location-Id' => (string) $locationId] : []);
            $gate = $this->withHeaders($gateHeaders)->getJson('/api/countries/list')->getStatusCode() === 200;

            $this->assertSame(in_array('Countries.list', $profile, true), $gate, "gate and profile disagree {$label}");
        }

        $this->withoutHeader('X-Location-Id');

        // The grant sits on the branch only: the zone has no Countries.list, the branch has.
        $this->withHeaders($headers + ['X-Location-Id' => (string) $this->zone->id])->getJson('/api/countries/list')->assertForbidden();
        $this->withHeaders($headers + ['X-Location-Id' => (string) $this->branch->id])->getJson('/api/countries/list')->assertOk();
        $this->withoutHeader('X-Location-Id')->getJson('/api/countries/list')->assertOk(); // org-wide union
    }

    public function test_renaming_a_permission_rewrites_roles_and_assignments(): void
    {
        $role = $this->makeCustomRole($this->org, 'Zone manager', ['Countries.list', 'Countries.view']);
        $member = $this->makeMember($this->org, 'viewer');
        $row = UserLocationsModel::where('user_id', $member->id)->first();
        $row->update(['granted_permissions' => ['Countries.list'], 'denied_permissions' => ['Countries.view']]);
        $before = $this->service->orgWide($member, $this->org->id);
        $this->assertTrue($this->has($before, 'Countries.list'));

        $permission = PermissionsModel::where('name', 'Countries.list')->first();
        $this->actingAsOwner();
        $this->putJson("/api/permissions/{$permission->uuid}/edit", [
            'name' => 'Countries.browse', 'title' => $permission->title, 'module' => $permission->module,
        ])->assertOk();

        $this->assertSame(['Countries.browse', 'Countries.view'], $role->fresh()->permissions);
        $this->assertSame(['Countries.browse'], $row->fresh()->granted_permissions);
        $this->assertSame(['Countries.view'], $row->fresh()->denied_permissions);
        $this->assertTrue($this->has($this->service->orgWide($member, $this->org->id), 'Countries.browse'), 'cache was busted by the rename');
    }

    public function test_assignment_permissions_must_exist_and_cannot_be_both_granted_and_denied(): void
    {
        $member = $this->makeMember($this->org, 'viewer');
        $row = UserLocationsModel::where('user_id', $member->id)->first();
        $this->actingAsOwner();

        $this->postJson("/api/user-locations/{$row->uuid}/manage-permissions", ['granted_permissions' => ['Nope.nothing']])
            ->assertStatus(422);
        $this->postJson("/api/user-locations/{$row->uuid}/manage-permissions", ['granted_permissions' => ['Countries.list'], 'denied_permissions' => ['Countries.list']])
            ->assertStatus(422);
        $this->postJson("/api/user-locations/{$row->uuid}/manage-permissions", ['granted_permissions' => ['Countries.list'], 'denied_permissions' => ['Countries.view']])
            ->assertOk();

        $this->assertSame(['Countries.list'], $row->fresh()->granted_permissions);
    }

    public function test_a_role_saved_with_a_full_set_keeps_exactly_that_set(): void
    {
        $role = $this->makeCustomRole($this->org, 'Zone manager', ['Countries.list']);
        $this->actingAsOwner();

        $this->postJson("/api/roles/{$role->uuid}/manage-permissions", ['permissions' => ['Countries.view']])->assertOk();
        $this->assertSame(['Countries.view'], $role->fresh()->permissions, 'no Dashboard defaults forced in after creation');

        $this->postJson("/api/roles/{$role->uuid}/manage-permissions", ['permissions' => []])->assertOk();
        $this->assertSame([], $role->fresh()->permissions);

        $this->postJson("/api/roles/{$role->uuid}/manage-permissions", ['permissions' => ['Nope.nothing']])->assertStatus(422);
    }

    private function actingAsOwner(): void
    {
        $this->withHeaders($this->asMember($this->makeMember($this->org, 'owner'), $this->org));
    }
}
