<?php

namespace App\Modules\Kernel\Access\Roles\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

class RolesDeleteServiceTest extends RolesTestCase
{
    public function test_can_delete_role(): void
    {
        $fixture = $this->createRoleFixture();

        $response = $this->deleteJson("/api/roles/{$fixture->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSoftDeleted('roles', ['id' => $fixture->id]);
    }

    /**
     * The permissions JSON array is cleared as part of the delete itself
     * (RolesDeleteService::process()), independent of soft-delete.
     */
    public function test_deleting_a_role_clears_its_permissions(): void
    {
        $fixture = $this->createRoleFixture(['permissions' => ['Countries.list', 'Countries.view']]);

        $this->deleteJson("/api/roles/{$fixture->uuid}/delete")->assertStatus(200);

        $this->assertSame([], $fixture->fresh()->permissions);
    }

    /**
     * RolesDeleteService::beforeDelete() blocks deletion while any user is
     * directly assigned to this role via their primary
     * user_locations.role_id (RolesModel::users(), a hasManyThrough).
     */
    public function test_cannot_delete_role_with_assigned_user(): void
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

        $response = $this->deleteJson("/api/roles/{$fixture->uuid}/delete");

        $response->assertStatus(422)
            ->assertJson(['status' => false]);

        $this->assertDatabaseHas('roles', ['id' => $fixture->id, 'deleted_at' => null]);
    }

    public function test_cannot_delete_role_without_permission(): void
    {
        $fixture = $this->createRoleFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->deleteJson("/api/roles/{$fixture->uuid}/delete");

        $response->assertStatus(403);
    }
}
