<?php

namespace App\Modules\Kernel\Places\LocationTypes\Tests;

class LocationTypesListServiceTest extends LocationTypesTestCase
{
    public function test_can_list_location_types(): void
    {
        $f1 = $this->createLocationTypeFixture();
        $f2 = $this->createLocationTypeFixture();
        $f3 = $this->createLocationTypeFixture();

        $response = $this->getJson('/api/location-types/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_cannot_list_location_types_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/location-types/list');

        $response->assertStatus(403);
    }

    public function test_cannot_bulk_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/location-types/bulk-action', []);

        $response->assertStatus(403);
    }
}
