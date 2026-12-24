<?php

namespace App\Modules\Kernel\Users\Users\Tests;

class UsersDeleteServiceTest extends UsersTestCase
{
    public function test_can_delete_user(): void
    {
        $fixture = $this->createUserFixture();

        $response = $this->deleteJson("/api/users/{$fixture->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSoftDeleted('users', ['id' => $fixture->id]);
    }

    public function test_cannot_delete_user_without_permission(): void
    {
        $fixture = $this->createUserFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->deleteJson("/api/users/{$fixture->uuid}/delete");

        $response->assertStatus(403);
    }
}
