<?php

namespace App\Modules\Core\Approvals\RequestTypeSteps\Tests;

class RequestTypeStepsActivityListServiceTest extends RequestTypeStepsTestCase
{
    public function test_can_view_request_type_step_activity_history(): void
    {
        $fixture = $this->createRequestTypeStepFixture();

        $response = $this->getJson("/api/request-type-steps/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
