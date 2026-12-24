<?php

namespace App\Modules\Core\Places\Wards\Tests;

class WardsDeleteServiceTest extends WardsTestCase
{
    public function test_can_delete_ward(): void
    {
        $fixture = $this->createWardFixture();

        $response = $this->deleteJson("/api/wards/{$fixture->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSoftDeleted('wards', ['id' => $fixture->id]);
    }

    public function test_cannot_delete_ward_without_permission(): void
    {
        $fixture = $this->createWardFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->deleteJson("/api/wards/{$fixture->uuid}/delete");

        $response->assertStatus(403);
    }
}
