<?php

namespace App\Modules\Kernel\Organizations\Organizations\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * organizations are root locations, and one organization can never read, reference or
 * change another's rows. Org A is the seeded organization; org B is a second root.
 */
class OrganizationIsolationTest extends TestCase
{
    private LocationsModel $orgA;

    private LocationsModel $orgB;

    /** A user of both organizations, with every permission (the DEVELOPER role). */
    private UsersModel $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->orgA = Organizations::find($this->organizationId());
        $this->orgB = LocationsModel::factory()->root()->create(['name' => 'Pwani Agro Dealers']);
        $this->user = UsersModel::factory()->create();
        $this->assign($this->user, $this->orgA, primary: true);
        $this->assign($this->user, $this->orgB, primary: true);
    }

    private function assign(UsersModel $user, LocationsModel $location, bool $primary = false, int $roleId = RolesModel::DEVELOPER): UserLocationsModel
    {
        return UserLocationsModel::create([
            'user_id' => $user->id,
            'location_id' => $location->id,
            'role_id' => $roleId,
            'is_primary' => $primary,
            'roles' => [],
            'created_by_id' => UsersModel::SYSTEM,
        ]);
    }

    private function inB(callable $callback): mixed
    {
        return CurrentOrganization::instance()->run($this->orgB, $callback);
    }

    private function signedInTo(LocationsModel $organization): static
    {
        Sanctum::actingAs($this->user);

        return $this->withHeader('X-Organization', $organization->slug);
    }

    private function listUuids(string $path): array
    {
        $response = $this->getJson("/api/{$path}/list?per_page=200")->assertOk();

        return array_column($response->json('data.data'), 'uuid');
    }

    public function test_a_root_location_is_an_organization_with_a_slug_and_points_to_itself(): void
    {
        $this->assertSame($this->orgB->id, $this->orgB->organization_id);
        $this->assertSame('pwani-agro-dealers', $this->orgB->slug);

        $branch = LocationsModel::factory()->create(['parent_id' => $this->orgB->id]);
        $this->assertSame($this->orgB->id, $branch->organization_id);

        $this->assertEqualsCanonicalizing(
            [$this->orgA->id, $this->orgB->id],
            Organizations::query()->pluck('id')->all()
        );
    }

    public function test_an_unknown_organization_is_not_found_and_a_user_outside_it_is_refused(): void
    {
        $outsider = UsersModel::factory()->create();
        $this->assign($outsider, $this->orgA, primary: true);
        Sanctum::actingAs($outsider);

        $this->withHeader('X-Organization', 'no-such-org')->getJson('/api/locations/list')->assertStatus(404);
        $this->withHeader('X-Organization', $this->orgB->slug)->getJson('/api/locations/list')->assertStatus(403);
        $this->withHeader('X-Organization', $this->orgA->slug)->getJson('/api/locations/list')->assertOk();
    }

    public function test_without_a_header_a_user_works_in_their_primary_organization(): void
    {
        $userInB = UsersModel::factory()->create();
        $this->assign($userInB, $this->orgB, primary: true);
        $branchInB = $this->inB(fn () => LocationsModel::factory()->create(['parent_id' => $this->orgB->id]));
        Sanctum::actingAs($userInB);

        $uuids = $this->listUuids('locations');

        $this->assertContains($branchInB->uuid, $uuids);
        $this->assertNotContains($this->orgA->uuid, $uuids);
    }

    public function test_lists_and_views_never_show_another_organizations_rows(): void
    {
        $rows = $this->inB(fn () => [
            'locations' => LocationsModel::factory()->create(['parent_id' => $this->orgB->id]),
            'location-types' => LocationTypesModel::factory()->create(),
            'roles' => RolesModel::create(['name' => 'Zone manager', 'role_type' => 'custom', 'status_id' => StatusesModel::ACTIVE, 'permissions' => [], 'created_by_id' => UsersModel::SYSTEM]),
            'request-types' => $this->modelOf('RequestTypes')::factory()->create(),
            'requests' => $this->modelOf('Requests')::factory()->create(),
            // Owners and Admins see every delegation; anyone else sees those from or to them.
            'approval-delegations' => $this->modelOf('ApprovalDelegations')::factory()->create(['delegator_user_id' => $this->user->id]),
        ]);

        foreach ($rows as $path => $row) {
            if (! ModuleRegistry::isEnabled(Str::studly($path))) {
                continue; // a switched-off feature has no list to leak from
            }
            $row = $row->fresh();
            $this->assertSame($this->orgB->id, $row->organization_id, "{$path} row was not stamped with org B");

            $this->signedInTo($this->orgA);
            $this->assertNotContains($row->uuid, $this->listUuids($path), "{$path} list leaked an org B row into org A");
            $this->getJson("/api/{$path}/{$row->uuid}/view")->assertStatus(404);

            $this->signedInTo($this->orgB);
            $this->assertContains($row->uuid, $this->listUuids($path), "{$path} list is missing its own org's row");
        }
    }

    public function test_shared_system_rows_are_visible_in_every_organization(): void
    {
        $systemRole = RolesModel::find(MainRoles::idFor('editor')); // the platform developer role is not listed in organizations
        $this->assertNull($systemRole->organization_id);

        $this->signedInTo($this->orgB);
        $this->assertContains($systemRole->uuid, $this->listUuids('roles'));
    }

    public function test_a_write_cannot_reference_another_organizations_row(): void
    {
        $parentInB = $this->inB(fn () => LocationsModel::factory()->create(['parent_id' => $this->orgB->id]));

        $payload = [
            'name' => 'Arusha branch',
            'code' => 'ARU-01',
            'location_type_id' => 7,
            'status_id' => StatusesModel::ACTIVE,
        ];

        $this->signedInTo($this->orgA)
            ->postJson('/api/locations/create', $payload + ['parent_id' => $parentInB->id])
            ->assertStatus(422)->assertJsonValidationErrors(['parent_id']);

        $this->signedInTo($this->orgA)
            ->postJson('/api/locations/create', $payload + ['parent_id' => $this->orgA->id])
            ->assertStatus(201)->assertJsonPath('data.organization_id', $this->orgA->id);
    }

    public function test_names_are_unique_per_organization_not_globally(): void
    {
        $this->inB(fn () => LocationsModel::factory()->create(['parent_id' => $this->orgB->id, 'name' => 'Arusha', 'code' => 'ARU']));

        $payload = ['name' => 'Arusha', 'code' => 'ARU', 'location_type_id' => 7, 'parent_id' => $this->orgA->id, 'status_id' => StatusesModel::ACTIVE];

        $this->signedInTo($this->orgA)->postJson('/api/locations/create', $payload)->assertStatus(201);
        $this->signedInTo($this->orgA)->postJson('/api/locations/create', $payload)
            ->assertStatus(422)->assertJsonValidationErrors(['name', 'code']);
    }

    public function test_an_organization_setting_overrides_the_app_default_for_that_organization_only(): void
    {
        $setting = SettingsModel::withoutGlobalScopes()->whereNull('organization_id')->where('type', 'string')
            ->where('is_readonly', false)->where('is_env_backed', false)->firstOrFail();
        $appDefault = SettingsModel::getSetting($setting->key);

        $this->signedInTo($this->orgB)
            ->putJson("/api/settings/group/{$setting->group}", ['settings' => [$setting->key => 'Pwani value']])
            ->assertOk();

        $this->assertSame('Pwani value', $this->inB(fn () => SettingsModel::getSetting($setting->key)));
        $this->assertSame($appDefault, CurrentOrganization::instance()->run($this->orgA, fn () => SettingsModel::getSetting($setting->key)), 'org A must keep the app default');
        $this->assertSame($setting->value, $setting->fresh()->value, 'the shared app-wide row must not change');
    }

    public function test_the_primary_assignment_is_per_organization(): void
    {
        $user = UsersModel::factory()->create();
        $inA = $this->assign($user, $this->orgA, primary: true);
        $branchInB = $this->inB(fn () => LocationsModel::factory()->create(['parent_id' => $this->orgB->id]));

        // a user of another organization is invited, never added by their number
        $this->signedInTo($this->orgB)->postJson('/api/users/invite', [
            'contact' => $user->email,
            'main_role' => RolesModel::ADMIN,
            'locations' => [$branchInB->uuid],
        ])->assertStatus(201);

        $this->assertTrue((bool) $inA->fresh()->is_primary, 'a primary in org B must not unset the primary in org A');
        $this->assertSame((int) MainRoles::idFor(RolesModel::ADMIN, $this->orgB->id), Organizations::mainRoleId($user, $this->orgB->id));
        $this->assertTrue(Organizations::hasUser($user, $this->orgB->id));
    }
}
