<?php

namespace App\Modules\Kernel\Users\UserLocations\Tests;

class UserLocationsListServiceTest extends UserLocationsTestCase
{
    public function test_can_list_user_locations(): void
    {
        $f1 = $this->createUserLocationFixture();
        $f2 = $this->createUserLocationFixture();
        $f3 = $this->createUserLocationFixture();

        $response = $this->getJson('/api/user-locations/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_cannot_list_user_locations_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/user-locations/list');

        $response->assertStatus(403);
    }

    public function test_cannot_bulk_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/user-locations/bulk-action', []);

        $response->assertStatus(403);
    }
}
