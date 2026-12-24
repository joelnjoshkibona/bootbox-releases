<?php

namespace App\Modules\Kernel\Organizations\Organizations\Tests;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** a member's permissions are those of the organization in the request, never the union across organizations. */
class OrganizationPermissionScopeTest extends TestCase
{
    private LocationsModel $orgA;

    private LocationsModel $orgB;

    private UsersModel $user;

    private RolesModel $admin;

    private RolesModel $viewer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = Organizations::find($this->organizationId());
        $this->orgB = LocationsModel::factory()->root()->create(['name' => 'Pwani Agro Dealers']);
        $this->user = UsersModel::factory()->create();

        [$this->admin, $this->viewer] = CurrentOrganization::instance()->outside(fn () => [
            $this->role('Admin', ['Locations.list', 'Locations.view']),
            $this->role('Viewer', []),
        ]);

        // Admin in A, viewer in B.
        $this->assign($this->orgA, $this->admin);
        $this->assign($this->orgB, $this->viewer);
    }

    private function role(string $name, array $permissions): RolesModel
    {
        return RolesModel::create([
            'name' => $name, 'role_type' => 'system', 'status_id' => StatusesModel::ACTIVE, 'organization_id' => null,
            'permissions' => PermissionsModel::query()->whereIn('name', $permissions)->pluck('name')->all(),
            'created_by_id' => UsersModel::SYSTEM,
        ]);
    }

    private function assign(LocationsModel $location, RolesModel $role, array $overrides = []): UserLocationsModel
    {
        return UserLocationsModel::create($overrides + [
            'user_id' => $this->user->id, 'location_id' => $location->id, 'role_id' => $role->id,
            'is_primary' => true, 'roles' => [], 'created_by_id' => UsersModel::SYSTEM,
        ]);
    }

    public function test_a_permission_only_the_admin_role_has_is_allowed_in_a_and_forbidden_in_b(): void
    {
        Sanctum::actingAs($this->user);

        $this->withHeader('X-Organization', $this->orgA->slug)->getJson('/api/locations/list')->assertOk();
        $this->withHeader('X-Organization', $this->orgB->slug)->getJson('/api/locations/list')->assertForbidden();
    }

    public function test_without_a_header_the_primary_organization_decides(): void
    {
        Sanctum::actingAs($this->user);

        // Defaults to the first primary assignment: organization A.
        $this->getJson('/api/locations/list')->assertOk();
    }

    public function test_the_location_header_cannot_borrow_another_organizations_assignment(): void
    {
        Sanctum::actingAs($this->user);
        $branchInA = LocationsModel::factory()->create(['parent_id' => $this->orgA->id]);

        // A location of organization A, asked for while working in B: no assignment there counts.
        $this->withHeader('X-Organization', $this->orgB->slug)->withHeader('X-Location-Id', (string) $branchInA->id)
            ->getJson('/api/locations/list')->assertForbidden();
        $this->withHeader('X-Organization', $this->orgA->slug)->withHeader('X-Location-Id', (string) $branchInA->id)
            ->getJson('/api/locations/list')->assertOk();
    }

    public function test_granted_and_denied_permissions_on_a_row_apply_only_in_their_organization(): void
    {
        $listId = 'Locations.list';
        UserLocationsModel::query()->where('location_id', $this->orgB->id)->update(['granted_permissions' => [$listId]]);
        UserLocationsModel::query()->where('location_id', $this->orgA->id)->update(['denied_permissions' => [$listId]]);
        Sanctum::actingAs($this->user);

        $this->withHeader('X-Organization', $this->orgA->slug)->getJson('/api/locations/list')->assertForbidden();
        $this->withHeader('X-Organization', $this->orgB->slug)->getJson('/api/locations/list')->assertOk();
    }

    public function test_the_profile_lists_the_permissions_of_the_current_organization(): void
    {
        Sanctum::actingAs($this->user);

        $inA = $this->withHeader('X-Organization', $this->orgA->slug)->getJson('/api/profile')->assertOk()->json('data.permissions');
        $inB = $this->withHeader('X-Organization', $this->orgB->slug)->getJson('/api/profile')->assertOk()->json('data.permissions');

        $this->assertEqualsCanonicalizing(['Locations.list', 'Locations.view'], $inA);
        $this->assertSame([], $inB);
    }

    public function test_the_profile_for_one_location_ignores_assignments_in_other_organizations(): void
    {
        Sanctum::actingAs($this->user);
        $branchInA = LocationsModel::factory()->create(['parent_id' => $this->orgA->id]);

        $asA = $this->withHeader('X-Organization', $this->orgA->slug)->getJson('/api/profile?location_id='.$branchInA->id)->assertOk();
        $this->assertEqualsCanonicalizing(['Locations.list', 'Locations.view'], $asA->json('data.permissions'));

        $asB = $this->withHeader('X-Organization', $this->orgB->slug)->getJson('/api/profile?location_id='.$branchInA->id)->assertOk();
        $this->assertSame([], $asB->json('data.permissions'));
        $this->assertNull($asB->json('data.role'));
    }
}
