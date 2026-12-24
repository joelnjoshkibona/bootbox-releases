<?php

namespace App\Modules\Kernel\Users\Users\Tests;

class UsersActivityListServiceTest extends UsersTestCase
{
    public function test_can_view_user_activity_history(): void
    {
        $fixture = $this->createUserFixture();

        $response = $this->getJson("/api/users/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
