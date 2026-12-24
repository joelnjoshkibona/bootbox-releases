<?php

namespace App\Modules\Core\Approvals\RequestTypes\Tests;

class RequestTypesActivityListServiceTest extends RequestTypesTestCase
{
    public function test_can_view_request_type_activity_history(): void
    {
        $fixture = $this->createRequestTypeFixture();

        $response = $this->getJson("/api/request-types/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
