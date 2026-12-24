<?php

namespace App\Modules\Kernel\Users\UserLocations\Tests;

use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

class UserLocationsDeleteCheckServiceTest extends UserLocationsTestCase
{
    public function test_delete_check_reports_no_blocking_relationships(): void
    {
        // createUserLocationFixture() defaults is_primary to true, which the
        // is_primary guard below would block on -- override it, and give the
        // user a sibling row so the only_location guard doesn't fire either.
        // This test is specifically about the GENERIC relationship checks
        // (created/updated records), decoupled from those two guards. The
        // sibling needs its OWN location_id -- createUserLocationFixture()
        // defaults location_id to the same value for every call, and
        // (user_id, location_id) is uniquely constrained.
        $userId = UsersModel::factory()->create()->id;
        $fixture = $this->createUserLocationFixture(['user_id' => $userId, 'is_primary' => false]);
        $this->createUserLocationFixture([
            'user_id' => $userId,
            'location_id' => LocationsModel::factory()->create()->id,
            'is_primary' => false,
        ]);

        $response = $this->getJson("/api/user-locations/{$fixture->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', true);
    }

    public function test_delete_check_blocks_the_primary_location_even_with_a_sibling_present(): void
    {
        $userId = UsersModel::factory()->create()->id;
        $primary = $this->createUserLocationFixture(['user_id' => $userId, 'is_primary' => true]);
        $this->createUserLocationFixture([
            'user_id' => $userId,
            'location_id' => LocationsModel::factory()->create()->id,
            'is_primary' => false,
        ]);

        $response = $this->getJson("/api/user-locations/{$primary->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', false);
        $names = array_column($response->json('data.relationships'), 'name');
        $this->assertContains('primary_location', $names);
        $this->assertNotContains('only_location', $names);
    }

    public function test_delete_check_blocks_a_non_primary_only_location(): void
    {
        $fixture = $this->createUserLocationFixture(['is_primary' => false]);

        $response = $this->getJson("/api/user-locations/{$fixture->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', false);
        $names = array_column($response->json('data.relationships'), 'name');
        $this->assertContains('only_location', $names);
        $this->assertNotContains('primary_location', $names);
    }

    public function test_delete_check_blocks_with_both_guards_when_the_last_remaining_location_is_also_primary(): void
    {
        $fixture = $this->createUserLocationFixture(['is_primary' => true]);

        $response = $this->getJson("/api/user-locations/{$fixture->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', false);
        $names = array_column($response->json('data.relationships'), 'name');
        $this->assertContains('primary_location', $names);
        $this->assertContains('only_location', $names);
    }
}
