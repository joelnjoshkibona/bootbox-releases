<?php

namespace App\Modules\Kernel\Places\LocationTypes\Tests;

class LocationTypesDeleteServiceTest extends LocationTypesTestCase
{
    public function test_can_delete_location_type(): void
    {
        $fixture = $this->createLocationTypeFixture();

        $response = $this->deleteJson("/api/location-types/{$fixture->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSoftDeleted('location_types', ['id' => $fixture->id]);
    }

    public function test_cannot_delete_location_type_without_permission(): void
    {
        $fixture = $this->createLocationTypeFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->deleteJson("/api/location-types/{$fixture->uuid}/delete");

        $response->assertStatus(403);
    }
}
