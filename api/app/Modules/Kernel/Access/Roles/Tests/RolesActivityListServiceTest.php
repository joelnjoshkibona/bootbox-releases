<?php

namespace App\Modules\Kernel\Access\Roles\Tests;

class RolesActivityListServiceTest extends RolesTestCase
{
    public function test_can_view_role_activity_history(): void
    {
        $fixture = $this->createRoleFixture();

        $response = $this->getJson("/api/roles/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
