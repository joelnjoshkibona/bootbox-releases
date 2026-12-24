<?php

namespace App\Modules\Core\Approvals\RequestItems\Tests;

class RequestItemsDeleteServiceTest extends RequestItemsTestCase
{
    public function test_can_delete_request_item(): void
    {
        $fixture = $this->createRequestItemFixture();

        $response = $this->deleteJson("/api/request-items/{$fixture->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSoftDeleted('request_items', ['id' => $fixture->id]);
    }

    public function test_cannot_delete_request_item_without_permission(): void
    {
        $fixture = $this->createRequestItemFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->deleteJson("/api/request-items/{$fixture->uuid}/delete");

        $response->assertStatus(403);
    }
}
