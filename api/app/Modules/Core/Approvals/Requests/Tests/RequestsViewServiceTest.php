<?php

namespace App\Modules\Core\Approvals\Requests\Tests;

class RequestsViewServiceTest extends RequestsTestCase
{
    public function test_can_view_request(): void
    {
        $fixture = $this->createRequestFixture();

        $response = $this->getJson("/api/requests/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $fixture->uuid)
            ->assertJsonPath('data.number', $fixture->number);
    }

    public function test_cannot_view_request_without_permission(): void
    {
        $fixture = $this->createRequestFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/requests/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
