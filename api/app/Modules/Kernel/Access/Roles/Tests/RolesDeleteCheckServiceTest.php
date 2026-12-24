<?php

namespace App\Modules\Kernel\Access\Roles\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

class RolesDeleteCheckServiceTest extends RolesTestCase
{
    /**
     * System roles (role_type === 'system') can never be deleted, regardless
     * of whether any user/location actually references them.
     */
    public function test_delete_check_blocks_deletion_for_system_role(): void
    {
        $fixture = $this->createRoleFixture(['role_type' => 'system']);

        $response = $this->getJson("/api/roles/{$fixture->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', false);

        $relationships = collect($response->json('data.relationships'))->pluck('name');
        $this->assertTrue($relationships->contains('is_system'));
    }

    /**
     * A user directly assigned via their primary user_locations.role_id
     * (RolesModel::users(), a hasManyThrough) blocks deletion.
     */
    public function test_delete_check_reports_blocking_relationship_for_role_with_assigned_user(): void
    {
        $fixture = $this->createRoleFixture(['role_type' => 'custom']);
        $user = UsersModel::factory()->create();
        UserLocationsModel::create([
            'user_id' => $user->id,
            'location_id' => 1,
            'role_id' => $fixture->id,
            'is_primary' => true,
            'roles' => [],
            'created_by_id' => UsersModel::DEVELOPER,
        ]);

        $response = $this->getJson("/api/roles/{$fixture->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', false);

        $relationships = collect($response->json('data.relationships'))->pluck('name');
        $this->assertTrue($relationships->contains('users'));
    }

    /**
     * user_locations.roles is a JSON array of EXTRA role ids a user holds at
     * a location, beyond their primary user_locations.role_id — that also
     * blocks deletion, independently of the direct-assignment check above.
     */
    public function test_delete_check_reports_blocking_relationship_for_role_referenced_in_extra_roles_json_column(): void
    {
        $fixture = $this->createRoleFixture(['role_type' => 'custom']);
        $user = UsersModel::factory()->create();
        $otherRole = $this->createRoleFixture(['role_type' => 'custom']);
        UserLocationsModel::create([
            'user_id' => $user->id,
            'location_id' => 1,
            'role_id' => $otherRole->id,
            'is_primary' => true,
            'roles' => [$fixture->id],
            'created_by_id' => UsersModel::DEVELOPER,
        ]);

        $response = $this->getJson("/api/roles/{$fixture->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', false);

        $relationships = collect($response->json('data.relationships'))->pluck('name');
        $this->assertTrue($relationships->contains('user_location_roles'));
    }
}
