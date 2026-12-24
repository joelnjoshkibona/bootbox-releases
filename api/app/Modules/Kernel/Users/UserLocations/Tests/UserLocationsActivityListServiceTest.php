<?php

namespace App\Modules\Kernel\Users\UserLocations\Tests;

class UserLocationsActivityListServiceTest extends UserLocationsTestCase
{
    public function test_can_view_user_location_activity_history(): void
    {
        $fixture = $this->createUserLocationFixture();

        $response = $this->getJson("/api/user-locations/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
