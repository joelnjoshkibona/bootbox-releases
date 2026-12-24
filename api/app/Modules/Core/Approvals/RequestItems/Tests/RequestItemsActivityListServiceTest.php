<?php

namespace App\Modules\Core\Approvals\RequestItems\Tests;

class RequestItemsActivityListServiceTest extends RequestItemsTestCase
{
    public function test_can_view_request_item_activity_history(): void
    {
        $fixture = $this->createRequestItemFixture();

        $response = $this->getJson("/api/request-items/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
