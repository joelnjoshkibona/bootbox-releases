<?php

namespace App\Modules\Core\Places\Wards\Tests;

class WardsActivityListServiceTest extends WardsTestCase
{
    public function test_can_view_ward_activity_history(): void
    {
        $fixture = $this->createWardFixture();

        $response = $this->getJson("/api/wards/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
