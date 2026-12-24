<?php

namespace App\Modules\Core\Places\Wards\Tests;

class WardsViewServiceTest extends WardsTestCase
{
    public function test_can_view_ward(): void
    {
        $fixture = $this->createWardFixture();

        $response = $this->getJson("/api/wards/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $fixture->uuid)
            ->assertJsonPath('data.name', $fixture->name);
    }

    public function test_cannot_view_ward_without_permission(): void
    {
        $fixture = $this->createWardFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/wards/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
