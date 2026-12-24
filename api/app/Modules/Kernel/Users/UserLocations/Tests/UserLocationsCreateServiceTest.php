<?php

namespace App\Modules\Kernel\Users\UserLocations\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

class UserLocationsCreateServiceTest extends UserLocationsTestCase
{
    public function test_can_create_user_location(): void
    {
        $payload = [
            'user_id' => UsersModel::factory()->create()->id,
            'location_id' => UserLocationsModel::where('user_id', UsersModel::DEVELOPER)->value('location_id') ?? LocationsModel::factory()->create()->id,
            'role_id' => RolesModel::factory()->create()->id,
            'is_primary' => true,
            'roles' => [RolesModel::factory()->create(['role_type' => 'custom'])->id],
            'granted_permissions' => ['Countries.list'],
            'denied_permissions' => ['Countries.view'],
        ];

        $response = $this->postJson('/api/user-locations/create', $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.user_id', $payload['user_id'])
            ->assertJsonPath('data.location_id', $payload['location_id'])
            ->assertJsonPath('data.role_id', $payload['role_id'])
            ->assertJsonPath('data.is_primary', $payload['is_primary'])
            ->assertJsonPath('data.roles', $payload['roles'])
            ->assertJsonPath('data.granted_permissions', $payload['granted_permissions'])
            ->assertJsonPath('data.denied_permissions', $payload['denied_permissions'])
            ->assertJsonPath('data.created_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('user_locations', ['user_id' => $payload['user_id']]);
    }

    public function test_cannot_create_user_location_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/user-locations/create', []);

        $response->assertStatus(403);
    }

    public function test_creating_a_second_primary_location_unsets_the_first(): void
    {
        $user = UsersModel::factory()->create();
        $roleId = RolesModel::factory()->create()->id;

        $firstLocationId = LocationsModel::factory()->create()->id;
        $first = $this->createUserLocationFixture([
            'user_id' => $user->id,
            'location_id' => $firstLocationId,
            'role_id' => $roleId,
            'is_primary' => true,
        ]);

        // Sent through the real HTTP endpoint, so it must sit inside the
        // developer's own locations now that create validates location_id
        // against the acting user's accessible set (plan 039's
        // AccessibleLocation rule) -- $firstLocationId above bypasses
        // validation via createUserLocationFixture() and needs no such fix.
        $devLocationId = UserLocationsModel::where(
            'user_id',
            UsersModel::DEVELOPER
        )->value('location_id');
        $secondLocationId = LocationsModel::factory()->create([
            'parent_id' => $devLocationId,
        ])->id;
        $payload = [
            'user_id' => $user->id,
            'location_id' => $secondLocationId,
            'role_id' => $roleId,
            'is_primary' => true,
            'roles' => [],
            'granted_permissions' => [],
            'denied_permissions' => [],
        ];

        $response = $this->postJson('/api/user-locations/create', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('data.is_primary', true);

        $this->assertDatabaseHas('user_locations', ['id' => $first->id, 'is_primary' => false]);
    }
}
