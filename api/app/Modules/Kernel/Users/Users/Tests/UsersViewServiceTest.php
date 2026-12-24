<?php

namespace App\Modules\Kernel\Users\Users\Tests;

class UsersViewServiceTest extends UsersTestCase
{
    public function test_can_view_user(): void
    {
        $fixture = $this->createOrganizationUserFixture();

        $response = $this->getJson("/api/users/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $fixture->uuid)
            ->assertJsonPath('data.name', $fixture->name);
    }

    public function test_cannot_view_user_without_permission(): void
    {
        $fixture = $this->createUserFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/users/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
