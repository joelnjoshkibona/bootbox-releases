<?php

namespace App\Modules\Kernel\Access\Roles\Tests;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\Users\UsersModel;

class RolesEditServiceTest extends RolesTestCase
{
    public function test_can_edit_role(): void
    {
        $fixture = $this->createRoleFixture();

        $payload = [
            'name' => 'Updated Name '.uniqid(),
            'description' => 'Updated Description '.uniqid(),
            'role_type' => 'Updated RoleType '.uniqid(),
            'status_id' => StatusesModel::factory()->create()->id,
            'permissions' => ['Countries.list'],
        ];

        $response = $this->putJson("/api/roles/{$fixture->uuid}/edit", $payload);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', $payload['name'])
            ->assertJsonPath('data.description', $payload['description'])
            ->assertJsonPath('data.role_type', $fixture->role_type) // the type never changes
            ->assertJsonPath('data.status_id', $payload['status_id'])
            ->assertJsonPath('data.permissions', $payload['permissions'])
            ->assertJsonPath('data.updated_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('roles', [
            'uuid' => $fixture->uuid,
            'name' => $payload['name'],
            'description' => $payload['description'],
            'role_type' => $fixture->role_type,
            'status_id' => $payload['status_id'],
        ]);
    }

    public function test_cannot_edit_role_without_permission(): void
    {
        $fixture = $this->createRoleFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->putJson("/api/roles/{$fixture->uuid}/edit", []);

        $response->assertStatus(403);
    }
}
