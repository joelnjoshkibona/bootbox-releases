<?php

namespace App\Modules\Kernel\Content\Statuses\Tests;

class StatusesViewServiceTest extends StatusesTestCase
{
    public function test_can_view_status(): void
    {
        $fixture = $this->createStatusFixture();

        $response = $this->getJson("/api/statuses/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $fixture->uuid)
            ->assertJsonPath('data.name', $fixture->name);
    }

    public function test_cannot_view_status_without_permission(): void
    {
        $fixture = $this->createStatusFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/statuses/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
