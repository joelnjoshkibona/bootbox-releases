<?php

namespace App\Modules\Kernel\Places\Locations\Tests;

use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

class LocationsUserLocationsServiceTest extends LocationsTestCase
{
    public function test_can_list_user_locations_delegation(): void
    {
        $parent = $this->createLocationFixture();

        $response = $this->getJson("/api/locations/{$parent->uuid}/user-locations/list");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);
    }

    public function test_can_delete_user_locations_delegation_item(): void
    {
        // Fetches are now location-scoped (plan 031) — same reasoning as
        // the view test above.
        $devLocationId = (int) UserLocationsModel::where('user_id', UsersModel::DEVELOPER)->value('location_id');
        $parent = $this->createLocationFixture(['parent_id' => $devLocationId]);
        // Not the user's primary or only location: those are refused by the delete check, which the
        // server now enforces too.
        $user = UsersModel::factory()->create();
        UserLocationsModel::factory()->create(['user_id' => $user->id, 'location_id' => $devLocationId, 'is_primary' => true]);
        $related = UserLocationsModel::factory()->create(['user_id' => $user->id, 'location_id' => $parent->id, 'is_primary' => false]);

        $response = $this->deleteJson("/api/locations/{$parent->uuid}/user-locations/{$related->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);
    }
}
