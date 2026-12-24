<?php

namespace App\Modules\Kernel\Users\UserLocations\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

class UserLocationsEditServiceTest extends UserLocationsTestCase
{
    public function test_can_edit_user_location(): void
    {
        $fixture = $this->createUserLocationFixture();

        $payload = [
            'user_id' => UsersModel::factory()->create()->id,
            'location_id' => UserLocationsModel::where('user_id', UsersModel::DEVELOPER)->value('location_id') ?? LocationsModel::factory()->create()->id,
            'role_id' => RolesModel::factory()->create()->id,
            'is_primary' => true,
            'roles' => [RolesModel::factory()->create(['role_type' => 'custom'])->id],
            'granted_permissions' => ['Countries.list'],
            'denied_permissions' => ['Countries.view'],
        ];

        $response = $this->putJson("/api/user-locations/{$fixture->uuid}/edit", $payload);

        $response->assertStatus(200)
            ->assertJsonPath('data.user_id', $payload['user_id'])
            ->assertJsonPath('data.location_id', $payload['location_id'])
            ->assertJsonPath('data.role_id', $payload['role_id'])
            ->assertJsonPath('data.is_primary', $payload['is_primary'])
            ->assertJsonPath('data.roles', $payload['roles'])
            ->assertJsonPath('data.granted_permissions', $payload['granted_permissions'])
            ->assertJsonPath('data.denied_permissions', $payload['denied_permissions'])
            ->assertJsonPath('data.updated_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('user_locations', [
            'uuid' => $fixture->uuid,
            'user_id' => $payload['user_id'],
            'location_id' => $payload['location_id'],
            'role_id' => $payload['role_id'],
            'is_primary' => $payload['is_primary'],
        ]);
    }

    public function test_cannot_edit_user_location_without_permission(): void
    {
        $fixture = $this->createUserLocationFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->putJson("/api/user-locations/{$fixture->uuid}/edit", []);

        $response->assertStatus(403);
    }

    public function test_editing_a_row_to_primary_unsets_the_users_other_primary_row(): void
    {
        // Fetches are now location-scoped (plan 031) — both rows must sit
        // inside the developer's own accessible locations, or editing the
        // target 404s the same way an out-of-scope record does everywhere
        // else.
        $devLocationId = (int) UserLocationsModel::where('user_id', UsersModel::DEVELOPER)->value('location_id');
        $user = UsersModel::factory()->create();
        $roleId = RolesModel::factory()->create()->id;

        $existingPrimary = $this->createUserLocationFixture([
            'user_id' => $user->id,
            'location_id' => LocationsModel::factory()->create(['parent_id' => $devLocationId])->id,
            'role_id' => $roleId,
            'is_primary' => true,
        ]);

        $target = $this->createUserLocationFixture([
            'user_id' => $user->id,
            'location_id' => LocationsModel::factory()->create(['parent_id' => $devLocationId])->id,
            'role_id' => $roleId,
            'is_primary' => false,
        ]);

        $payload = [
            'user_id' => $user->id,
            'location_id' => $target->location_id,
            'role_id' => $roleId,
            'is_primary' => true,
            'roles' => [],
            'granted_permissions' => [],
            'denied_permissions' => [],
        ];

        $response = $this->putJson("/api/user-locations/{$target->uuid}/edit", $payload);

        $response->assertStatus(200)
            ->assertJsonPath('data.is_primary', true);

        $this->assertDatabaseHas('user_locations', ['id' => $existingPrimary->id, 'is_primary' => false]);
        $this->assertDatabaseHas('user_locations', ['id' => $target->id, 'is_primary' => true]);
    }
}
