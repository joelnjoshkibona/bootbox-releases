<?php

namespace App\Modules\Kernel\Access\Permissions\Tests;

class PermissionsViewServiceTest extends PermissionsTestCase
{
    public function test_can_view_permission(): void
    {
        $fixture = $this->createPermissionFixture();

        $response = $this->getJson("/api/permissions/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $fixture->uuid)
            ->assertJsonPath('data.name', $fixture->name);
    }

    public function test_cannot_view_permission_without_permission(): void
    {
        $fixture = $this->createPermissionFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/permissions/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
