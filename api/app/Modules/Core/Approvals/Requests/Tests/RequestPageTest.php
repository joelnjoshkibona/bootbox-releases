<?php

namespace App\Modules\Core\Approvals\Requests\Tests;

use App\Modules\Core\Approvals\ApprovalDelegations\ApprovalDelegationsModel;
use App\Modules\Core\Approvals\RequestApprovals\RequestApprovalsModel;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalService;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\Notifications\NotificationDeliveriesModel;
use Tests\Support\ApprovalDoubles\SampleActionDouble;
use Tests\Support\WorksWithApprovals;
use Tests\TestCase;

/** The request page: RequestView, complete a short step, cancel, remind, and who may do each. */
class RequestPageTest extends TestCase
{
    use WorksWithApprovals;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpApprovals();
    }

    protected function tearDown(): void
    {
        $this->tearDownApprovals();
        parent::tearDown();
    }

    public function test_the_request_view_has_the_contract_shape(): void
    {
        $request = $this->raised('Jobs.reopen', 'She brought it back.');

        $view = $this->getJson("/api/requests/{$request->uuid}/view", $this->as($this->rehema))->assertOk()->json('data');

        $this->assertSame(['uuid', 'number', 'status', 'not_run_reason', 'creates', 'changes', 'rows', 'type', 'subject', 'requester', 'location', 'note', 'created_at', 'current_step', 'steps', 'acting_for', 'can_complete', 'can_cancel', 'can_remind'], array_keys($view));
        $this->assertSame(['uuid', 'name', 'code', 'icon', 'effect'], array_keys($view['type']));
        $this->assertSame(['type' => 'job', 'id' => $this->branch->uuid, 'kind' => 'job', 'ref' => 'J-1297', 'label' => 'J-1297 · Arusha Branch', 'path' => null], $view['subject']);
        $this->assertSame(['uuid' => $this->rehema->uuid, 'name' => 'Rehema Mrema', 'initials' => 'RM'], $view['requester']);
        $this->assertSame(['uuid' => $this->branch->uuid, 'name' => 'Arusha Branch'], $view['location']);
        $this->assertSame('She brought it back.', $view['note']);
        $this->assertSame(0, $view['current_step']);
        $this->assertSame([
            'name' => 'The owner', 'rule' => 'Any 1: Owner (main role)', 'state' => 'current', 'required' => 1, 'need' => 1, 'got' => 0,
            'escalated' => false, 'short' => false, 'users' => [['uuid' => $this->amina->uuid, 'name' => 'Amina Juma', 'why' => 'Owner (main role)']], 'decisions' => [],
        ], $view['steps'][0]);
        $this->assertNull($view['acting_for']);
        $this->assertFalse($view['can_complete']);
        $this->assertTrue($view['can_cancel']);
        $this->assertTrue($view['can_remind']);
    }

    public function test_someone_outside_the_request_cannot_see_it(): void
    {
        $request = $this->raised('Jobs.reopen');
        $stranger = $this->makeMember($this->org, 'viewer', [], $this->makeBranch($this->org, 'Other branch'));

        $this->getJson("/api/requests/{$request->uuid}/view", $this->as($stranger))->assertNotFound();
    }

    public function test_a_two_user_step_waits_for_both_and_moves_to_in_review(): void
    {
        $this->twoUsersTransfer();
        $third = $this->makeMember($this->org, 'admin', [], null, ['name' => 'Neema Kimaro']);
        $request = $this->raised('Assets.transfer');

        $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve', 'comment' => 'OK'], $this->as($this->omari))->assertOk()
            ->assertJsonPath('data.status', 'in_review')
            ->assertJsonPath('data.steps.0.got', 1)
            ->assertJsonPath('data.steps.0.need', 2)
            ->assertJsonPath('data.acting_for', null);
        $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve'], $this->as($this->omari))->assertStatus(422);

        $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve'], $this->as($third))->assertOk()->assertJsonPath('data.status', 'approved');
    }

    public function test_one_user_gives_one_approval_per_step_even_as_a_delegate(): void
    {
        // Omari approves the two-user Transfer for himself; Amina's delegation to him does not let him add hers.
        $this->twoUsersTransfer();
        ApprovalDelegationsModel::query()->create([
            'delegator_user_id' => $this->amina->id, 'delegate_user_id' => $this->omari->id, 'valid_from' => now()->subDay()->toDateString(),
            'valid_to' => now()->addDays(4)->toDateString(), 'status' => 'active', 'created_by_id' => $this->amina->id,
        ]);
        $request = $this->raised('Assets.transfer');

        $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve'], $this->as($this->omari))->assertOk()
            ->assertJsonPath('data.steps.0.got', 1)->assertJsonPath('data.acting_for', null);
        $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve'], $this->as($this->omari))->assertStatus(422);
        $this->getJson("/api/requests/{$request->uuid}/view", $this->as($this->amina))->assertOk()->assertJsonPath('data.acting_for', ['self' => true]);
    }

    public function test_an_owner_completes_a_step_left_short_and_it_is_logged_as_an_override(): void
    {
        // Amina asks on a workflow needing 2 of Hamisi and Baraka; Hamisi approves, Baraka leaves: the step is short,
        // has every approval it can get, and the Owner (Amina) completes it.
        $hamisi = $this->makeMember($this->org, 'viewer', [], $this->branch, ['name' => 'Hamisi Swai']);
        $baraka = $this->makeMember($this->org, 'viewer', [], $this->branch, ['name' => 'Baraka Mushi']);
        $type = $this->type('Assets.adjust');
        RequestTypeStepsModel::query()->where('request_type_id', $type->id)->update([
            'approver_role_ids' => json_encode([]), 'approver_user_ids' => json_encode([$hamisi->id, $baraka->id]), 'required_approvals' => 2,
        ]);
        $request = app(ApprovalService::class)->submit(null, (int) $type->id, [], null, 'Torn bags', $this->branch->id, ['label' => 'ADJ-0031'], $this->amina->id);
        $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve'], $this->as($hamisi))->assertOk()->assertJsonPath('data.status', 'in_review');
        $baraka->update(['status_id' => StatusesModel::INACTIVE]);

        $view = $this->getJson("/api/requests/{$request->uuid}/view", $this->as($this->amina))->assertOk()->json('data');
        $this->assertTrue($view['steps'][0]['short']);
        $this->assertTrue($view['can_complete']);
        $this->getJson("/api/requests/{$request->uuid}/view", $this->as($this->omari))->assertOk()->assertJsonPath('data.can_complete', false);
        $this->postJson("/api/requests/{$request->uuid}/complete-step", [], $this->as($this->omari))->assertForbidden();

        $done = $this->postJson("/api/requests/{$request->uuid}/complete-step", [], $this->as($this->amina))->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->json('data.steps.0.decisions');
        $this->assertSame([false, true], array_column($done, 'override'));
        $this->assertSame('Completed by the Owner: not enough users can approve this step.', $done[1]['comment']);
        $this->assertDatabaseHas('request_approvals', ['request_id' => $request->id, 'approver_user_id' => $this->amina->id, 'is_owner_override' => true]);
        $this->assertSame([['Assets.adjust', 'approved', $request->number]], SampleActionDouble::$ran);
    }

    public function test_only_the_requester_cancels_and_only_while_open(): void
    {
        $request = $this->raised('Claims.create');

        $this->postJson("/api/requests/{$request->uuid}/cancel", [], $this->as($this->amina))->assertForbidden();
        $this->postJson("/api/requests/{$request->uuid}/cancel", [], $this->as($this->rehema))->assertOk()
            ->assertJsonPath('data.status', 'canceled')
            ->assertJsonPath('data.steps.0.state', 'canceled')
            ->assertJsonPath('data.can_cancel', false)
            ->assertJsonPath('data.can_remind', false);
        $this->postJson("/api/requests/{$request->uuid}/cancel", [], $this->as($this->rehema))->assertStatus(422);
        $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve'], $this->as($this->amina))->assertStatus(422);
    }

    public function test_the_requester_owner_and_admins_can_send_a_reminder_to_who_has_not_acted(): void
    {
        $request = $this->raised('Assets.count');
        $officer2 = $this->makeMember($this->org, 'viewer', [$this->fieldOfficer], $this->branch, ['name' => 'Juma']);

        $this->postJson("/api/requests/{$request->uuid}/remind", [], $this->as($officer2))->assertForbidden();
        foreach ([$this->rehema, $this->omari, $this->amina] as $who) {
            $this->postJson("/api/requests/{$request->uuid}/remind", [], $this->as($who))->assertOk()->assertJsonPath('data.can_remind', true);
        }

        $this->assertSame(3, NotificationDeliveriesModel::query()
            ->where('notifiable_id', $request->id)->where('event', 'remind')->where('channel', 'in_app')->where('user_id', $this->amina->id)->count());
    }

    public function test_a_delegate_sees_whom_they_act_for_and_the_decision_says_so(): void
    {
        ApprovalDelegationsModel::query()->create([
            'delegator_user_id' => $this->amina->id, 'delegate_user_id' => $this->omari->id, 'valid_from' => now()->subDay()->toDateString(),
            'valid_to' => now()->addDays(4)->toDateString(), 'reason' => 'Buying trip to Arusha', 'status' => 'active', 'created_by_id' => $this->amina->id,
        ]);
        $request = $this->raised('Budgets.edit');

        $this->getJson("/api/requests/{$request->uuid}/view", $this->as($this->omari))->assertOk()
            ->assertJsonPath('data.acting_for.self', false)
            ->assertJsonPath('data.acting_for.for.name', 'Amina Juma')
            ->assertJsonPath('data.acting_for.until', now()->addDays(4)->toDateString());

        $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'approve'], $this->as($this->omari))->assertOk()
            ->assertJsonPath('data.steps.0.decisions.0.by.name', 'Amina Juma')
            ->assertJsonPath('data.steps.0.decisions.0.acted_by.name', 'Omari Mwinyi');
        $this->assertNotNull(RequestApprovalsModel::query()->where('request_id', $request->id)->value('approval_delegation_id'));
    }

    public function test_a_delegation_limited_to_other_types_does_not_count(): void
    {
        $delegation = ApprovalDelegationsModel::query()->create([
            'delegator_user_id' => $this->amina->id, 'delegate_user_id' => $this->omari->id, 'valid_from' => now()->subDay()->toDateString(),
            'valid_to' => now()->addDays(4)->toDateString(), 'status' => 'active', 'created_by_id' => $this->amina->id,
        ]);
        $delegation->requestTypes()->sync([$this->type('Jobs.reopen')->id]);
        $request = $this->raised('Budgets.edit');

        $this->getJson("/api/requests/{$request->uuid}/view", $this->as($this->omari))->assertOk()->assertJsonPath('data.acting_for', null);
    }

    /** The Transfer workflow as the demo has it: 2 users of Owner or Admin. */
    private function twoUsersTransfer(): void
    {
        RequestTypeStepsModel::query()->where('request_type_id', $this->type('Assets.transfer')->id)->update([
            'name' => 'Owner and manager',
            'approver_role_ids' => json_encode([MainRoles::sharedIdFor('owner'), MainRoles::sharedIdFor('admin')]),
            'required_approvals' => 2,
        ]);
    }
}
