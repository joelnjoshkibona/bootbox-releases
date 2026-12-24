<?php

namespace App\Modules\Kernel\Users\Users\Tests;

use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;

class UsersDeleteCheckServiceTest extends UsersTestCase
{
    /** a user assigned nowhere in the current organization is not reachable from it (it used to report can_delete = true). */
    public function test_delete_check_does_not_reach_a_user_outside_the_current_organization(): void
    {
        $fixture = $this->createUserFixture();

        $this->getJson("/api/users/{$fixture->uuid}/delete/check")->assertNotFound();
    }

    public function test_delete_check_reports_blocking_relationship_when_a_dependent_record_exists(): void
    {
        $fixture = $this->createUserFixture();
        UserLocationsModel::factory()->create(['user_id' => $fixture->id]);

        $response = $this->getJson("/api/users/{$fixture->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', false);
    }
}
