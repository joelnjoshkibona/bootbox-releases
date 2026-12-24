<?php

namespace App\Modules\Kernel\Places\Locations\Tests;

class LocationsDeleteServiceTest extends LocationsTestCase
{
    public function test_can_delete_location(): void
    {
        $fixture = $this->createLocationFixture();

        $response = $this->deleteJson("/api/locations/{$fixture->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSoftDeleted('locations', ['id' => $fixture->id]);
    }

    public function test_cannot_delete_location_without_permission(): void
    {
        $fixture = $this->createLocationFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->deleteJson("/api/locations/{$fixture->uuid}/delete");

        $response->assertStatus(403);
    }
}
