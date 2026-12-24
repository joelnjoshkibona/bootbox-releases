<?php

namespace App\Modules\Core\Approvals\Requests\Tests;

class RequestsActivityListServiceTest extends RequestsTestCase
{
    public function test_can_view_request_activity_history(): void
    {
        $fixture = $this->createRequestFixture();

        $response = $this->getJson("/api/requests/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
