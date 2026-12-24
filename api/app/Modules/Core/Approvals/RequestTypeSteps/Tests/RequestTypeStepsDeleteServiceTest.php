<?php

namespace App\Modules\Core\Approvals\RequestTypeSteps\Tests;

class RequestTypeStepsDeleteServiceTest extends RequestTypeStepsTestCase
{
    public function test_can_delete_request_type_step(): void
    {
        $fixture = $this->createRequestTypeStepFixture();

        $response = $this->deleteJson("/api/request-type-steps/{$fixture->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSoftDeleted('request_type_steps', ['id' => $fixture->id]);
    }

    public function test_cannot_delete_request_type_step_without_permission(): void
    {
        $fixture = $this->createRequestTypeStepFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->deleteJson("/api/request-type-steps/{$fixture->uuid}/delete");

        $response->assertStatus(403);
    }
}
