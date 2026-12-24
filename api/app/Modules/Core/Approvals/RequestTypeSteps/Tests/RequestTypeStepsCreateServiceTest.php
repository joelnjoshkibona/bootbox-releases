<?php

namespace App\Modules\Core\Approvals\RequestTypeSteps\Tests;

use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Users\Users\UsersModel;

class RequestTypeStepsCreateServiceTest extends RequestTypeStepsTestCase
{
    public function test_can_create_request_type_step(): void
    {
        $approver = UsersModel::factory()->create();
        $payload = [
            'request_type_id' => RequestTypesModel::factory()->create()->id,
            'step_no' => 1,
            'approver_role_ids' => null,
            'approver_permission_ids' => null,
            'approver_user_ids' => [$approver->id],
            'required_approvals' => 1,
        ];

        $response = $this->postJson('/api/request-type-steps/create', $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.request_type_id', $payload['request_type_id'])
            ->assertJsonPath('data.step_no', $payload['step_no'])
            ->assertJsonPath('data.approver_user_ids', [$approver->id])
            ->assertJsonPath('data.approver_combinator', RequestTypeStepsModel::COMBINATOR_OR)
            ->assertJsonPath('data.required_approvals', $payload['required_approvals'])
            ->assertJsonPath('data.created_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('request_type_steps', ['request_type_id' => $payload['request_type_id']]);
    }

    public function test_create_request_type_step_validation_fails_when_no_dimension_is_set(): void
    {
        $payload = [
            'request_type_id' => RequestTypesModel::factory()->create()->id,
            'step_no' => 1,
            'approver_role_ids' => null,
            'approver_permission_ids' => null,
            'approver_user_ids' => null,
            'required_approvals' => 1,
        ];

        $response = $this->postJson('/api/request-type-steps/create', $payload);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['approver_user_ids']);
    }

    public function test_can_create_a_step_that_combines_role_and_permission_with_and(): void
    {
        $role = RolesModel::factory()->create();
        $permission = PermissionsModel::factory()->create();

        $payload = [
            'request_type_id' => RequestTypesModel::factory()->create()->id,
            'step_no' => 1,
            'approver_role_ids' => [$role->id],
            'approver_permission_ids' => [$permission->id],
            'approver_combinator' => RequestTypeStepsModel::COMBINATOR_AND,
            'required_approvals' => 1,
        ];

        $response = $this->postJson('/api/request-type-steps/create', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('data.approver_role_ids', [$role->id])
            ->assertJsonPath('data.approver_permission_ids', [$permission->id])
            ->assertJsonPath('data.approver_combinator', RequestTypeStepsModel::COMBINATOR_AND);
    }

    public function test_cannot_create_request_type_step_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/request-type-steps/create', []);

        $response->assertStatus(403);
    }
}
