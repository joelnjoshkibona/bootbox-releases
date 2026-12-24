<?php

namespace App\Modules\Kernel\Places\Locations\Tests;

class LocationsActivityListServiceTest extends LocationsTestCase
{
    public function test_can_view_location_activity_history(): void
    {
        $fixture = $this->createLocationFixture();

        $response = $this->getJson("/api/locations/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
