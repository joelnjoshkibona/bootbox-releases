<?php

namespace App\Modules\Kernel\Users\Users\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

class UsersCreateServiceTest extends UsersTestCase
{
    public function test_can_create_user(): void
    {
        // location_id/role_id are not users-table columns -- they're
        // required, stripped server-side, and fed into a companion
        // UserLocations pivot row (see UsersCreateService::process()).
        // The location must sit inside the developer's own locations now
        // that create validates location_id against the acting user's
        // accessible set (plan 039's AccessibleLocation rule) -- a
        // foreign-root location is now rejected with 422.
        $devLocationId = UserLocationsModel::where(
            'user_id',
            UsersModel::DEVELOPER
        )->value('location_id');
        $location = LocationsModel::factory()->create([
            'parent_id' => $devLocationId,
        ]);
        $role = RolesModel::factory()->create();

        $payload = [
            'name' => 'Test Name '.uniqid(),
            'username' => 'Test Username '.uniqid(),
            'email' => 'test'.uniqid().'@example.com',
            'phone' => 'Test Phone '.uniqid(),
            'location_id' => $location->id,
            'role_id' => $role->id,
        ];

        $response = $this->postJson('/api/users/create', $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.name', $payload['name'])
            ->assertJsonPath('data.username', $payload['username'])
            ->assertJsonPath('data.email', $payload['email'])
            ->assertJsonPath('data.phone', $payload['phone'])
            // beforeCreate() always forces status_id to PENDING (invitation flow).
            ->assertJsonPath('data.status_id', (int) StatusesModel::PENDING)
            // last_logged_in_at is never client-settable on create (see
            // beforeCreate()'s docblock) -- stays null until a real login.
            ->assertJsonPath('data.last_logged_in_at', null)
            ->assertJsonPath('data.created_by_id', (int) UsersModel::DEVELOPER);

        // password is never returned (UsersModel::$hidden) -- this module
        // uses invitation-based onboarding, so no password is collected on
        // create at all; a temp, unusable one is set server-side instead.
        $response->assertJsonMissingPath('data.password');
        $response->assertJsonMissingPath('data.location_id');
        $response->assertJsonMissingPath('data.role_id');

        $this->assertDatabaseHas('users', ['username' => $payload['username']]);

        $userId = UsersModel::where('username', $payload['username'])->value('id');
        $this->assertDatabaseHas('user_locations', [
            'user_id' => $userId,
            'location_id' => $location->id,
            'role_id' => $role->id,
            'is_primary' => true,
        ]);
    }

    public function test_create_user_validation_fails_with_duplicate_username(): void
    {
        $fixture = $this->createUserFixture();

        $payload = [
            'name' => 'Test Name '.uniqid(),
            'username' => 'Test Username '.uniqid(),
            'email' => 'test'.uniqid().'@example.com',
            'phone' => 'Test Phone '.uniqid(),
            'password' => 'Test Password '.uniqid(),
        ];
        $payload['username'] = $fixture->username;

        $response = $this->postJson('/api/users/create', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['username']);
    }

    /**
     * Regression for a real live bug (found + fixed 2026-08-10): status_id,
     * password_set_at, and last_logged_in_at used to be plain validated
     * fields on Create, so a client-submitted value for any of them flowed
     * straight into the created row -- despite status_id always being
     * discarded in favor of PENDING, and password_set_at/last_logged_in_at
     * being conceptually system-only (written by the real password-set and
     * login flows, not the Create form). All three are now absent from
     * validateData()'s rules entirely, so submitting them -- even a garbage
     * or nonexistent status_id that would previously 422 -- is silently
     * ignored rather than either erroring or being persisted.
     */
    public function test_status_id_password_set_at_and_last_logged_in_at_are_ignored_on_create(): void
    {
        // Must sit inside the developer's own locations now that create
        // validates location_id against the acting user's accessible set
        // (plan 039's AccessibleLocation rule).
        $devLocationId = UserLocationsModel::where(
            'user_id',
            UsersModel::DEVELOPER
        )->value('location_id');
        $location = LocationsModel::factory()->create([
            'parent_id' => $devLocationId,
        ]);
        $role = RolesModel::factory()->create();

        $payload = [
            'name' => 'Test Name '.uniqid(),
            'username' => 'Test Username '.uniqid(),
            'email' => 'test'.uniqid().'@example.com',
            'phone' => 'Test Phone '.uniqid(),
            'location_id' => $location->id,
            'role_id' => $role->id,
            'status_id' => 999999999,
            'password_set_at' => now()->format('Y-m-d H:i:s'),
            'last_logged_in_at' => now()->format('Y-m-d H:i:s'),
        ];

        $response = $this->postJson('/api/users/create', $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.status_id', (int) StatusesModel::PENDING)
            ->assertJsonPath('data.last_logged_in_at', null);

        $this->assertDatabaseHas('users', [
            'username' => $payload['username'],
            'status_id' => StatusesModel::PENDING,
            'password_set_at' => null,
            'last_logged_in_at' => null,
        ]);
    }

    public function test_cannot_create_user_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/users/create', []);

        $response->assertStatus(403);
    }
}
