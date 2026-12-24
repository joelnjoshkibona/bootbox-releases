<?php

namespace App\Modules\Kernel\Places\LocationTypes\Tests;

class LocationTypesActivityListServiceTest extends LocationTypesTestCase
{
    public function test_can_view_location_type_activity_history(): void
    {
        $fixture = $this->createLocationTypeFixture();

        $response = $this->getJson("/api/location-types/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
