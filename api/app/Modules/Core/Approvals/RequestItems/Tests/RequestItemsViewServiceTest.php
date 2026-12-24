<?php

namespace App\Modules\Core\Approvals\RequestItems\Tests;

class RequestItemsViewServiceTest extends RequestItemsTestCase
{
    public function test_can_view_request_item(): void
    {
        $fixture = $this->createRequestItemFixture();

        $response = $this->getJson("/api/request-items/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $fixture->uuid)
            ->assertJsonPath('data.request_id', $fixture->request_id);
    }

    public function test_cannot_view_request_item_without_permission(): void
    {
        $fixture = $this->createRequestItemFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/request-items/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
