<?php

namespace App\Modules\Core\Approvals\RequestItems\Tests;

class RequestItemsListServiceTest extends RequestItemsTestCase
{
    public function test_can_list_request_items(): void
    {
        $f1 = $this->createRequestItemFixture();
        $f2 = $this->createRequestItemFixture();
        $f3 = $this->createRequestItemFixture();

        $response = $this->getJson('/api/request-items/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_cannot_list_request_items_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/request-items/list');

        $response->assertStatus(403);
    }

    public function test_cannot_bulk_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/request-items/bulk-action', []);

        $response->assertStatus(403);
    }
}
