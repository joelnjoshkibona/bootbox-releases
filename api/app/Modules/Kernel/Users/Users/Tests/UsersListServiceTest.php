<?php

namespace App\Modules\Kernel\Users\Users\Tests;

use Tests\Support\WorksInOrganizations;

class UsersListServiceTest extends UsersTestCase
{
    use WorksInOrganizations;

    public function test_soft_deleted_user_is_excluded_from_users_list(): void
    {
        $fixture = $this->createUserFixture();

        $this->deleteJson("/api/users/{$fixture->uuid}/delete")->assertStatus(200);

        $response = $this->getJson('/api/users/list');

        $response->assertStatus(200);

        $uuids = collect($response->json('data.data'))->pluck('uuid');
        $this->assertFalse($uuids->contains($fixture->uuid));
    }

    public function test_cannot_list_users_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/users/list');

        $response->assertStatus(403);
    }

    public function test_cannot_bulk_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/users/bulk-action', []);

        $response->assertStatus(403);
    }
}
