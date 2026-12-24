<?php

namespace App\Modules\Kernel\Places\LocationTypes\Tests;

class LocationTypesViewServiceTest extends LocationTypesTestCase
{
    public function test_can_view_location_type(): void
    {
        $fixture = $this->createLocationTypeFixture();

        $response = $this->getJson("/api/location-types/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $fixture->uuid)
            ->assertJsonPath('data.name', $fixture->name);
    }

    public function test_cannot_view_location_type_without_permission(): void
    {
        $fixture = $this->createLocationTypeFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/location-types/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
