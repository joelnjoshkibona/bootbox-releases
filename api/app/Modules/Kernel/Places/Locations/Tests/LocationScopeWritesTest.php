<?php

namespace App\Modules\Kernel\Places\Locations\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\Locations\Services\LocationContextService;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Rules\AccessibleLocation;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Plan 031 stopped a user from *reading* a record outside their assigned
 * locations by uuid. It deliberately left the write side open: nothing
 * stopped a create/edit from placing a record -- or, for Users, a location
 * assignment -- into a location the writer can never read back afterwards.
 *
 * `App\Platform\Rules\AccessibleLocation` closes it: a location-bearing
 * module's own `location_id` field now rejects any value outside the acting
 * user's own accessible set (assigned + descendant locations), the same set
 * `app(LocationContextService::class)->canUserAccessLocation()` already exposed.
 *
 * This file also covers the companion existence-leak fix: edit/delete on a
 * location-bearing model return 422, not 404, for a uuid that exists but is
 * scoped out -- matching "doesn't exist" so a caller can no longer tell the
 * two cases apart.
 *
 * @see AccessibleLocation
 * @see app(LocationContextService::class)->canUserAccessLocation()
 */
class LocationScopeWritesTest extends TestCase
{
    private function devLocationId(): int
    {
        return (int) UserLocationsModel::where('user_id', UsersModel::DEVELOPER)->value('location_id');
    }

    private function foreignLocationId(): int
    {
        return LocationsModel::factory()->root()->create()->id;
    }

    private function devDescendantLocationId(): int
    {
        return LocationsModel::factory()->create(['parent_id' => $this->devLocationId()])->id;
    }

    // ─── Step 2: write-side rejection/acceptance ─────────────────────────────

    public function test_user_locations_create_rejects_a_foreign_location_and_accepts_a_dev_descendant(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $foreignPayload = [
            'user_id' => UsersModel::factory()->create()->id,
            'location_id' => $this->foreignLocationId(),
            'role_id' => RolesModel::factory()->create()->id,
            'is_primary' => true,
            'roles' => [],
            'granted_permissions' => [],
            'denied_permissions' => [],
        ];
        $this->postJson('/api/user-locations/create', $foreignPayload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['location_id']);

        $devPayload = array_merge($foreignPayload, [
            'user_id' => UsersModel::factory()->create()->id,
            'location_id' => $this->devDescendantLocationId(),
        ]);
        $this->postJson('/api/user-locations/create', $devPayload)->assertStatus(201);
    }

    public function test_users_create_rejects_a_foreign_location(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $payload = [
            'name' => 'Test Name '.uniqid(),
            'username' => 'Test Username '.uniqid(),
            'email' => 'test'.uniqid().'@example.com',
            'phone' => 'Test Phone '.uniqid(),
            'location_id' => $this->foreignLocationId(),
            'role_id' => RolesModel::factory()->create()->id,
        ];

        $this->postJson('/api/users/create', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['location_id']);
    }

    public function test_users_manage_locations_assign_rejects_a_foreign_location_and_accepts_a_dev_descendant(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $target = UsersModel::factory()->create();
        $roleId = RolesModel::factory()->create()->id;

        $this->postJson("/api/users/{$target->uuid}/manage-locations", [
            'operation' => 'assign',
            'location_id' => $this->foreignLocationId(),
            'role_id' => $roleId,
        ])->assertStatus(422);

        $this->postJson("/api/users/{$target->uuid}/manage-locations", [
            'operation' => 'assign',
            'location_id' => $this->devDescendantLocationId(),
            'role_id' => $roleId,
        ])->assertStatus(200);
    }

    // ─── Step 3: existence leak -- 422, not 404, for a scoped-out uuid ──────

    private function userLocationAt(int $locationId, array $overrides = []): UserLocationsModel
    {
        return UserLocationsModel::create(array_merge([
            'user_id' => UsersModel::factory()->create()->id,
            'location_id' => $locationId,
            'role_id' => RolesModel::factory()->create()->id,
            'is_primary' => true,
            'roles' => ['test'],
            'granted_permissions' => ['Countries.list'],
            'denied_permissions' => ['Countries.view'],
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }

    public function test_edit_and_delete_return_422_not_404_for_a_foreign_location_row(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $foreign = $this->userLocationAt($this->foreignLocationId());

        $editPayload = [
            'user_id' => $foreign->user_id,
            'location_id' => $foreign->location_id,
            'role_id' => $foreign->role_id,
            'is_primary' => true,
            'roles' => [],
            'granted_permissions' => [],
            'denied_permissions' => [],
        ];
        $this->putJson("/api/user-locations/{$foreign->uuid}/edit", $editPayload)->assertStatus(422);
        $this->deleteJson("/api/user-locations/{$foreign->uuid}/delete")->assertStatus(422);
        $this->assertNotSoftDeleted('user_locations', ['uuid' => $foreign->uuid]);
    }

    public function test_edit_succeeds_for_a_dev_location_row(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $dev = $this->userLocationAt($this->devLocationId());

        $editPayload = [
            'user_id' => $dev->user_id,
            'location_id' => $dev->location_id,
            'role_id' => $dev->role_id,
            'is_primary' => true,
            'roles' => [],
            'granted_permissions' => [],
            'denied_permissions' => [],
        ];
        $this->putJson("/api/user-locations/{$dev->uuid}/edit", $editPayload)->assertStatus(200);
    }
}
