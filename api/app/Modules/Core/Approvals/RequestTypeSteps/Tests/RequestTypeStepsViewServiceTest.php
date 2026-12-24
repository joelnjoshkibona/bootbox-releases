<?php

namespace App\Modules\Core\Approvals\RequestTypeSteps\Tests;

class RequestTypeStepsViewServiceTest extends RequestTypeStepsTestCase
{
    public function test_can_view_request_type_step(): void
    {
        $fixture = $this->createRequestTypeStepFixture();

        $response = $this->getJson("/api/request-type-steps/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $fixture->uuid)
            ->assertJsonPath('data.request_type_id', $fixture->request_type_id);
    }

    public function test_cannot_view_request_type_step_without_permission(): void
    {
        $fixture = $this->createRequestTypeStepFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/request-type-steps/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
