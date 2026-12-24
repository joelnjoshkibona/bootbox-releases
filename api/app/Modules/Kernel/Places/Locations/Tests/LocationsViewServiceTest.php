<?php

namespace App\Modules\Kernel\Places\Locations\Tests;

class LocationsViewServiceTest extends LocationsTestCase
{
    public function test_can_view_location(): void
    {
        $fixture = $this->createLocationFixture();

        $response = $this->getJson("/api/locations/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $fixture->uuid)
            ->assertJsonPath('data.name', $fixture->name);
    }

    public function test_cannot_view_location_without_permission(): void
    {
        $fixture = $this->createLocationFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/locations/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
