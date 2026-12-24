<?php

namespace App\Modules\Kernel\Users\UserLocations\Tests;

class UserLocationsViewServiceTest extends UserLocationsTestCase
{
    public function test_can_view_user_location(): void
    {
        $fixture = $this->createUserLocationFixture();

        $response = $this->getJson("/api/user-locations/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $fixture->uuid)
            ->assertJsonPath('data.user_id', $fixture->user_id);
    }

    public function test_cannot_view_user_location_without_permission(): void
    {
        $fixture = $this->createUserLocationFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/user-locations/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
