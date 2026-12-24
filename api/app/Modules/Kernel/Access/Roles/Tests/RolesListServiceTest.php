<?php

namespace App\Modules\Kernel\Access\Roles\Tests;

class RolesListServiceTest extends RolesTestCase
{
    public function test_can_list_roles(): void
    {
        $f1 = $this->createRoleFixture();
        $f2 = $this->createRoleFixture();
        $f3 = $this->createRoleFixture();

        $response = $this->getJson('/api/roles/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_cannot_list_roles_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/roles/list');

        $response->assertStatus(403);
    }

    public function test_cannot_bulk_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/roles/bulk-action', []);

        $response->assertStatus(403);
    }
}
