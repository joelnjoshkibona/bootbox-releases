<?php

namespace App\Modules\Kernel\Places\Locations\Tests;

class LocationsListServiceTest extends LocationsTestCase
{
    public function test_can_list_locations(): void
    {
        $f1 = $this->createLocationFixture();
        $f2 = $this->createLocationFixture();
        $f3 = $this->createLocationFixture();

        $response = $this->getJson('/api/locations/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_cannot_list_locations_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/locations/list');

        $response->assertStatus(403);
    }

    public function test_cannot_bulk_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/locations/bulk-action', []);

        $response->assertStatus(403);
    }
}
