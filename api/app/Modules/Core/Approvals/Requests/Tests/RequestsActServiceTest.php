<?php

namespace App\Modules\Core\Approvals\Requests\Tests;

use App\Modules\Core\Approvals\ApprovalDelegations\ApprovalDelegationsModel;
use App\Modules\Core\Approvals\RequestApprovals\RequestApprovalsModel;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalService;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;

class RequestsActServiceTest extends RequestsTestCase
{
    public function test_the_named_approver_can_approve_a_single_step_request(): void
    {
        $approver = UsersModel::factory()->create();
        $type = $this->createRequestTypeWithStep($approver->id);
        $request = app(ApprovalService::class)->submit(null, $type->id, [], 500, 'Needs sign-off');

        $this->actingAsApprover($approver);
        $response = $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve']);

        $response->assertStatus(200)
            ->assertJsonPath('data.status', RequestsModel::STATUS_APPROVED)
            ->assertJsonPath('data.steps.0.state', 'done')
            ->assertJsonPath('data.steps.0.decisions.0.by.uuid', $approver->uuid)
            ->assertJsonPath('data.acting_for', null);

        $this->assertDatabaseHas('request_approvals', [
            'request_id' => $request->id,
            'approver_user_id' => $approver->id,
            'acted_by_user_id' => $approver->id,
            'decision' => RequestApprovalsModel::DECISION_APPROVED,
        ]);
    }

    public function test_the_requester_cannot_approve_their_own_request(): void
    {
        // The developer asks and is the only named approver: they are left out, and the step escalates.
        $type = $this->createRequestTypeWithStep((int) UsersModel::DEVELOPER);
        $request = app(ApprovalService::class)->submit(null, $type->id, [], 500);

        $view = $this->getJson("/api/requests/{$request->uuid}/view")->assertOk();
        $this->assertNotContains(UsersModel::find(UsersModel::DEVELOPER)->uuid, array_column($view->json('data.steps.0.users'), 'uuid'));
        $this->assertTrue($view->json('data.steps.0.escalated'));
        $this->assertNull($view->json('data.acting_for'));

        $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve'])->assertStatus(403);
    }

    public function test_rejecting_closes_the_request_and_requires_a_comment(): void
    {
        $approver = UsersModel::factory()->create();
        $type = $this->createRequestTypeWithStep($approver->id);
        $request = app(ApprovalService::class)->submit(null, $type->id, [], 500);
        $this->actingAsApprover($approver);

        $missingComment = $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'reject']);
        $missingComment->assertStatus(422)->assertJsonValidationErrors(['comment']);

        $response = $this->postJson("/api/requests/{$request->uuid}/act", [
            'decision' => 'reject',
            'comment' => 'Missing paperwork',
        ]);

        $response->assertStatus(200)->assertJsonPath('data.status', RequestsModel::STATUS_REJECTED);
    }

    public function test_approving_advances_to_the_next_step_instead_of_closing(): void
    {
        $stepOneApprover = UsersModel::factory()->create();
        $stepTwoApprover = UsersModel::factory()->create();
        $this->assignInOrganization($stepOneApprover->id);
        $this->assignInOrganization($stepTwoApprover->id);

        $type = RequestTypesModel::factory()->create(['requires_approval' => true, 'status_id' => (int) StatusesModel::ACTIVE]);
        RequestTypeStepsModel::factory()->create([
            'request_type_id' => $type->id,
            'step_no' => 1,
            'approver_role_ids' => null,
            'approver_permission_ids' => null,
            'approver_user_ids' => [$stepOneApprover->id],
            'required_approvals' => 1,
        ]);
        RequestTypeStepsModel::factory()->create([
            'request_type_id' => $type->id,
            'step_no' => 2,
            'approver_role_ids' => null,
            'approver_permission_ids' => null,
            'approver_user_ids' => [$stepTwoApprover->id],
            'required_approvals' => 1,
        ]);

        $request = app(ApprovalService::class)->submit(null, $type->id, [], 500);
        $this->assertSame(1, $request->current_step);

        $this->actingAsApprover($stepOneApprover);
        $response = $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve']);
        $response->assertStatus(200)
            ->assertJsonPath('data.status', RequestsModel::STATUS_IN_REVIEW)
            ->assertJsonPath('data.current_step', 1)
            ->assertJsonPath('data.steps.0.state', 'done')
            ->assertJsonPath('data.steps.1.state', 'current');
        $this->assertSame(2, $request->fresh()->current_step);

        $this->assertDatabaseHas('request_approvals', [
            'request_id' => $request->id,
            'step_no' => 2,
            'approver_user_id' => $stepTwoApprover->id,
            'decision' => RequestApprovalsModel::DECISION_PENDING,
        ]);
    }

    public function test_an_active_delegate_can_act_on_behalf_of_the_named_approver(): void
    {
        $approver = UsersModel::factory()->create();
        $delegate = UsersModel::factory()->create();

        $type = $this->createRequestTypeWithStep($approver->id);
        ApprovalDelegationsModel::create([
            'delegator_user_id' => $approver->id,
            'delegate_user_id' => $delegate->id,
            'valid_from' => now()->subDay()->toDateString(),
            'valid_to' => now()->addDay()->toDateString(),
            'status' => ApprovalDelegationsModel::STATUS_ACTIVE,
            'created_by_id' => UsersModel::DEVELOPER,
        ]);

        $request = app(ApprovalService::class)->submit(null, $type->id, [], 500);

        $this->actingAsApprover($delegate);
        $this->getJson("/api/requests/{$request->uuid}/view")->assertOk()
            ->assertJsonPath('data.acting_for.self', false)
            ->assertJsonPath('data.acting_for.for.uuid', $approver->uuid)
            ->assertJsonPath('data.acting_for.until', now()->addDay()->toDateString());

        $response = $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve']);

        $response->assertStatus(200)->assertJsonPath('data.status', RequestsModel::STATUS_APPROVED)
            ->assertJsonPath('data.steps.0.decisions.0.by.uuid', $approver->uuid)
            ->assertJsonPath('data.steps.0.decisions.0.acted_by.uuid', $delegate->uuid);

        $this->assertDatabaseHas('request_approvals', [
            'request_id' => $request->id,
            'approver_user_id' => $approver->id,
            'acted_by_user_id' => $delegate->id,
            'decision' => RequestApprovalsModel::DECISION_APPROVED,
        ]);
    }

    public function test_someone_who_is_not_the_approver_or_a_delegate_cannot_act(): void
    {
        $approver = UsersModel::factory()->create();
        $stranger = UsersModel::factory()->create();
        $type = $this->createRequestTypeWithStep($approver->id);
        $request = app(ApprovalService::class)->submit(null, $type->id, [], 500);

        $this->actingAsApprover($stranger);
        $response = $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve']);

        $response->assertStatus(403);
    }

    public function test_cannot_act_twice_on_the_same_step(): void
    {
        $approver = UsersModel::factory()->create();
        $this->assignInOrganization($approver->id);

        $type = RequestTypesModel::factory()->create(['requires_approval' => true, 'status_id' => (int) StatusesModel::ACTIVE]);
        RequestTypeStepsModel::factory()->create([
            'request_type_id' => $type->id,
            'step_no' => 1,
            'approver_role_ids' => null,
            'approver_permission_ids' => null,
            'approver_user_ids' => [$approver->id],
            'required_approvals' => 2,
        ]);

        $request = app(ApprovalService::class)->submit(null, $type->id, [], 500);
        $this->actingAsApprover($approver);

        $first = $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve']);
        $first->assertStatus(200);

        $second = $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve']);
        $second->assertStatus(422);
    }

    public function test_cannot_act_on_a_request_that_is_not_awaiting_a_decision(): void
    {
        $fixture = $this->createRequestFixture(['status' => RequestsModel::STATUS_DRAFT]);

        $response = $this->postJson('/api/requests/'.$fixture->uuid.'/act', ['decision' => 'approve']);

        $response->assertStatus(422);
    }

    public function test_and_combinator_requires_every_dimension_to_match_not_just_one(): void
    {
        $actPermissionIds = PermissionsModel::where('name', 'like', 'Requests.%')->pluck('name')->all();
        $requiredRole = RolesModel::factory()->create(['permissions' => $actPermissionIds]);
        $otherRole = RolesModel::factory()->create(['permissions' => $actPermissionIds]);

        $matchingApprover = UsersModel::factory()->create();
        UserLocationsModel::create([
            'user_id' => $matchingApprover->id, 'location_id' => 1, 'is_primary' => true,
            'role_id' => $requiredRole->id, 'roles' => [], 'created_by_id' => (int) UsersModel::DEVELOPER,
        ]);

        // Holds Requests.act (a permission the step also names), but via the WRONG role --
        // matches the permission dimension alone, which AND must refuse to accept by itself.
        $wrongRoleUser = UsersModel::factory()->create();
        UserLocationsModel::create([
            'user_id' => $wrongRoleUser->id, 'location_id' => 1, 'is_primary' => true,
            'role_id' => $otherRole->id, 'roles' => [], 'created_by_id' => (int) UsersModel::DEVELOPER,
        ]);

        $actPermissionId = PermissionsModel::where('name', 'Requests.act')->value('id');

        $type = RequestTypesModel::factory()->create([
            'requires_approval' => true,
            'status_id' => (int) StatusesModel::ACTIVE,
        ]);
        RequestTypeStepsModel::factory()->create([
            'request_type_id' => $type->id,
            'step_no' => 1,
            'approver_role_ids' => [$requiredRole->id],
            'approver_permission_ids' => [$actPermissionId],
            'approver_user_ids' => null,
            'approver_combinator' => RequestTypeStepsModel::COMBINATOR_AND,
            'required_approvals' => 1,
        ]);

        $request = app(ApprovalService::class)->submit(null, $type->id, [], 500);

        Sanctum::actingAs($wrongRoleUser);
        $wrongRoleResponse = $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve']);
        $wrongRoleResponse->assertStatus(403);

        Sanctum::actingAs($matchingApprover);
        $matchingResponse = $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve']);
        $matchingResponse->assertStatus(200)->assertJsonPath('data.status', RequestsModel::STATUS_APPROVED);
    }

    public function test_cannot_invoke_the_act_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $fixture = $this->createRequestFixture();

        $response = $this->postJson('/api/requests/'.$fixture->uuid.'/act', []);

        $response->assertStatus(403);
    }
}
