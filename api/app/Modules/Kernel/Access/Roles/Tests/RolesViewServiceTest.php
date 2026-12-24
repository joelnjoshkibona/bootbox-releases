<?php

namespace App\Modules\Kernel\Access\Roles\Tests;

class RolesViewServiceTest extends RolesTestCase
{
    public function test_can_view_role(): void
    {
        $fixture = $this->createRoleFixture();

        $response = $this->getJson("/api/roles/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $fixture->uuid)
            ->assertJsonPath('data.name', $fixture->name);
    }

    public function test_cannot_view_role_without_permission(): void
    {
        $fixture = $this->createRoleFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/roles/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
