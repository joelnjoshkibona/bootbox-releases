<?php

namespace App\Modules\Core\Approvals\RequestTypeSteps\Tests;

use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

class RequestTypeStepsEditServiceTest extends RequestTypeStepsTestCase
{
    public function test_can_edit_request_type_step(): void
    {
        $fixture = $this->createRequestTypeStepFixture();
        $approver = UsersModel::factory()->create();

        $payload = [
            'request_type_id' => $fixture->request_type_id,
            'step_no' => 2,
            'approver_role_ids' => null,
            'approver_permission_ids' => null,
            'approver_user_ids' => [$approver->id],
            'approver_combinator' => RequestTypeStepsModel::COMBINATOR_OR,
            'required_approvals' => 1,
        ];

        $response = $this->putJson("/api/request-type-steps/{$fixture->uuid}/edit", $payload);

        $response->assertStatus(200)
            ->assertJsonPath('data.request_type_id', $payload['request_type_id'])
            ->assertJsonPath('data.step_no', $payload['step_no'])
            ->assertJsonPath('data.approver_user_ids', [$approver->id])
            ->assertJsonPath('data.required_approvals', $payload['required_approvals'])
            ->assertJsonPath('data.updated_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('request_type_steps', [
            'uuid' => $fixture->uuid,
            'request_type_id' => $payload['request_type_id'],
            'step_no' => $payload['step_no'],
            'required_approvals' => $payload['required_approvals'],
        ]);
        $this->assertSame([$approver->id], $fixture->fresh()->approver_user_ids);
    }

    public function test_cannot_edit_a_step_into_having_no_approver(): void
    {
        $fixture = $this->createRequestTypeStepFixture();

        $response = $this->putJson("/api/request-type-steps/{$fixture->uuid}/edit", [
            'request_type_id' => $fixture->request_type_id,
            'step_no' => $fixture->step_no,
            'approver_role_ids' => null,
            'approver_permission_ids' => null,
            'approver_user_ids' => null,
            'required_approvals' => 1,
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['approver_user_ids']);
    }

    public function test_cannot_edit_request_type_step_without_permission(): void
    {
        $fixture = $this->createRequestTypeStepFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->putJson("/api/request-type-steps/{$fixture->uuid}/edit", []);

        $response->assertStatus(403);
    }
}
