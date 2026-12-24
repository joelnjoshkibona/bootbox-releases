<?php

namespace App\Modules\Kernel\Users\UserLocations\Tests;

class UserLocationsDeleteServiceTest extends UserLocationsTestCase
{
    public function test_can_delete_user_location(): void
    {
        $fixture = $this->createDeletableUserLocationFixture();

        $response = $this->deleteJson("/api/user-locations/{$fixture->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSoftDeleted('user_locations', ['id' => $fixture->id]);
    }

    public function test_cannot_delete_user_location_without_permission(): void
    {
        $fixture = $this->createUserLocationFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->deleteJson("/api/user-locations/{$fixture->uuid}/delete");

        $response->assertStatus(403);
    }
}
