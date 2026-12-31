<?php

namespace App\Modules\Core\Approvals\RequestTypes\Tests;

use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use Tests\Support\ApprovalDoubles\SampleActionDouble;
use Tests\Support\OffersThePlatformsRoles;
use Tests\Support\WorksWithApprovals;
use Tests\TestCase;

/** Configuration › Approval workflows: rows, capacity, save, switch on, actions, approver options, preview. */
class ApprovalWorkflowsEditorTest extends TestCase
{
    use OffersThePlatformsRoles;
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

    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'name' => 'Big claim',
            'code' => 'Claims.big',
            'description' => 'Large claims are checked.',
            'scope' => 'all',
            'active' => true,
            'notify' => ['channels' => ['in_app', 'email'], 'events' => ['waiting' => true, 'remind' => false, 'escalate' => true, 'decision' => true], 'remind_hours' => 12, 'remind_max' => 2],
            'steps' => [[
                'name' => 'The owner',
                'approvers' => [['kind' => 'main', 'id' => 'owner']],
                'combinator' => 'or',
                'required' => 1,
                'notify' => null,
            ]],
        ], $overrides);
    }

    public function test_the_list_rows_have_the_contract_shape(): void
    {
        $data = $this->getJson('/api/request-types/list?params[per_page]=100', $this->as($this->amina))->assertOk()->json('data.data');

        $samples = array_values(array_filter($data, fn ($row) => isset(SampleActionDouble::SAMPLES[$row['code']]))); // a product's own gated actions are listed too
        $this->assertSame(['Asset adjustment', 'Budget change', 'Claim', 'Count gap', 'Reopen job', 'Transfer', 'Visit check'], array_column($samples, 'name'));
        $undo = collect($data)->firstWhere('code', 'Jobs.reopen');
        $this->assertSame(['uuid', 'name', 'code', 'icon', 'description', 'active', 'scope', 'open_count', 'can_be_met', 'notify', 'steps'], array_keys($undo));
        $this->assertSame('Undo2', $undo['icon']);
        $this->assertTrue($undo['active']);
        $this->assertSame('all', $undo['scope']);
        $this->assertSame(0, $undo['open_count']);
        $this->assertTrue($undo['can_be_met']);
        $this->assertSame(['channels' => ['in_app', 'sms', 'push'], 'events' => ['waiting' => true, 'remind' => true, 'escalate' => true, 'decision' => true], 'remind_hours' => 24, 'remind_max' => 3], $undo['notify']);
        $step = $undo['steps'][0];
        $this->assertSame('The owner', $step['name']);
        $this->assertSame([['kind' => 'main', 'id' => 'owner', 'label' => 'Owner (main role)']], $step['approvers']);
        $this->assertSame(['n' => 1, 'min' => 1, 'ok' => true], $step['capacity']);
        $this->assertNull($step['notify']);

        $this->raised('Jobs.reopen');
        $this->getJson("/api/request-types/{$undo['uuid']}/view", $this->as($this->amina))->assertOk()->assertJsonPath('data.open_count', 1);
    }

    public function test_a_workflow_is_created_and_edited_with_its_steps(): void
    {
        $role = $this->fieldOfficer;
        $row = $this->postJson('/api/request-types/create', $this->payload([
            'steps' => [[
                'name' => 'Field officer first',
                'approvers' => [['kind' => 'role', 'id' => $role->uuid], ['kind' => 'user', 'id' => $this->omari->uuid]],
                'notify' => ['channels' => ['in_app', 'sms'], 'required' => true],
            ], [
                'name' => 'The owner', 'approvers' => [['kind' => 'main', 'id' => 'owner']], 'combinator' => 'or', 'required' => 1,
            ]],
        ]), $this->as($this->amina))->assertCreated()->json('data');

        $this->assertSame(['Field officer first', 'The owner'], array_column($row['steps'], 'name'));
        $this->assertSame([['kind' => 'role', 'id' => $role->uuid, 'label' => 'Field officer'], ['kind' => 'user', 'id' => $this->omari->uuid, 'label' => 'Omari Mwinyi']], $row['steps'][0]['approvers']);
        $this->assertSame(['channels' => ['in_app', 'sms'], 'required' => true], $row['steps'][0]['notify']);
        $this->assertSame(['in_app', 'email'], $row['notify']['channels']);
        $this->assertFalse($row['notify']['events']['remind']);
        $this->assertSame(12, $row['notify']['remind_hours']);

        // Reorder: the owner first, the field officer step dropped.
        $edited = $this->putJson("/api/request-types/{$row['uuid']}/edit", $this->payload([
            'name' => 'Big claim',
            'steps' => [['uuid' => $row['steps'][1]['uuid'], 'name' => 'Owner', 'approvers' => [['kind' => 'main', 'id' => 'owner']], 'required' => 1]],
        ]), $this->as($this->amina))->assertOk()->json('data');
        $this->assertSame($row['steps'][1]['uuid'], $edited['steps'][0]['uuid']);
        $this->assertSame('Owner', $edited['steps'][0]['name']);
        $type = RequestTypesModel::query()->where('uuid', $row['uuid'])->first();
        $this->assertSame([1], RequestTypeStepsModel::query()->where('request_type_id', $type->id)->pluck('step_no')->all());
    }

    public function test_save_is_blocked_while_a_step_cant_be_met(): void
    {
        $response = $this->postJson('/api/request-types/create', $this->payload([
            'steps' => [['approvers' => [['kind' => 'main', 'id' => 'owner'], ['kind' => 'main', 'id' => 'admin']], 'required' => 2]],
        ]), $this->as($this->amina))->assertStatus(422);

        $this->assertSame(
            ['2 users can approve this step; it needs at least 3 (2 approvals + 1, because the requester can’t approve their own request). Add approvers or lower the count.'],
            $response->json('errors')['steps.0.required']
        );
        $this->postJson('/api/request-types/create', $this->payload(['steps' => [['approvers' => [['kind' => 'main', 'id' => 'nobody']]]]]), $this->as($this->amina))
            ->assertStatus(422)->assertJsonValidationErrors(['steps.0.approvers']);
        $this->postJson('/api/request-types/create', ['steps' => []] + $this->payload(), $this->as($this->amina))->assertStatus(422)->assertJsonValidationErrors(['steps']);
        $this->postJson('/api/request-types/create', $this->payload(['name' => 'Reopen job']), $this->as($this->amina))->assertStatus(422)->assertJsonValidationErrors(['name']);
    }

    public function test_a_workflow_that_cant_be_met_is_flagged_and_cannot_be_switched_on(): void
    {
        $transfer = $this->type('Assets.transfer');
        RequestTypeStepsModel::query()->where('request_type_id', $transfer->id)->update([
            'approver_role_ids' => json_encode([MainRoles::sharedIdFor('owner'), MainRoles::sharedIdFor('admin')]), 'required_approvals' => 2,
        ]);
        $view = $this->getJson("/api/request-types/{$transfer->uuid}/view", $this->as($this->amina))->assertOk();
        $view->assertJsonPath('data.can_be_met', false)->assertJsonPath('data.steps.0.capacity', ['n' => 2, 'min' => 3, 'ok' => false]);

        $this->postJson("/api/request-types/{$transfer->uuid}/active", ['active' => false], $this->as($this->amina))->assertOk()->assertJsonPath('data.active', false);
        $this->postJson("/api/request-types/{$transfer->uuid}/active", ['active' => true], $this->as($this->amina))->assertStatus(422)
            ->assertJsonPath('message', 'Fix the workflow first');

        $this->makeUserIn($this->org, 'admin', [], null, ['name' => 'Neema Kimaro']);
        $this->postJson("/api/request-types/{$transfer->uuid}/active", ['active' => true], $this->as($this->amina))->assertOk()->assertJsonPath('data.active', true);
        $this->postJson("/api/request-types/{$transfer->uuid}/active", ['active' => false], $this->as($this->rehema))->assertForbidden();
    }

    public function test_actions_and_approver_options(): void
    {
        $actions = $this->getJson('/api/request-types/actions', $this->as($this->amina))->assertOk()->json('data');
        $actions = array_values(array_filter($actions, fn ($a) => isset(SampleActionDouble::SAMPLES[$a['code']]))); // a product's own gated actions are listed too
        // by module, then by name; each with the organization's workflow for it
        $this->assertSame(['Assets.adjust', 'Assets.count', 'Assets.transfer', 'Budgets.edit', 'Claims.create', 'Jobs.reopen', 'Visits.confirm'], array_column($actions, 'code'));
        $this->assertSame(
            ['code' => 'Jobs.reopen', 'module' => 'Jobs', 'module_title' => 'Jobs', 'kind' => 'action', 'permission' => 'Jobs.reopen', 'label' => 'Reopen job', 'icon' => 'Undo2', 'effect' => 'The job opens again, and the work it recorded is undone.'],
            array_diff_key($actions[5], ['workflow' => null]),
        );
        $this->assertSame([true, 'The owner'], [$actions[5]['workflow']['active'], $actions[5]['workflow']['steps'][0]['name']]);

        $groups = $this->getJson('/api/request-types/approver-options', $this->as($this->amina))->assertOk()->json('data');
        $this->assertSame(['Custom roles (at the location or above)', 'Main roles', 'Permission', 'User'], array_column($groups, 'group'));
        $this->assertSame([['kind' => 'role', 'id' => $this->fieldOfficer->uuid, 'label' => 'Field officer']], $groups[0]['options']);
        $this->assertSame(['owner', 'admin', 'editor'], array_slice(array_column($groups[1]['options'], 'id'), 0, 3)); // then a product's own main roles
        $this->assertContains(['kind' => 'perm', 'id' => 'Assets.transfer', 'label' => 'Anyone with Assets.transfer'], $groups[2]['options']);
        // the permissions of the gated actions, in the order the actions are declared
        $this->assertSame(array_keys(SampleActionDouble::SAMPLES), array_slice(array_column($groups[2]['options'], 'id'), 0, count(SampleActionDouble::SAMPLES))); // then the product's own
        $this->assertSame(['Amina Juma', 'Omari Mwinyi', 'Rehema Mrema'], array_column($groups[3]['options'], 'label'));
    }

    public function test_the_preview_says_who_it_would_go_to_and_the_capacity(): void
    {
        $data = $this->postJson('/api/request-types/preview', [
            'location_uuid' => $this->branch->uuid,
            'steps' => [
                ['approvers' => [['kind' => 'role', 'id' => $this->fieldOfficer->uuid]], 'combinator' => 'or', 'required' => 1],
                ['approvers' => [['kind' => 'main', 'id' => 'editor']], 'combinator' => 'or', 'required' => 2],
            ],
        ], $this->as($this->amina))->assertOk()->json('data.steps');

        $this->assertSame([['uuid' => $this->rehema->uuid, 'name' => 'Rehema Mrema', 'why' => 'Field officer at Arusha Branch']], $data[0]['users']);
        $this->assertSame(['n' => 1, 'min' => 1, 'ok' => true], $data[0]['capacity']);
        $this->assertTrue($data[1]['escalated']);
        $this->assertSame(['Amina Juma', 'Omari Mwinyi'], array_column($data[1]['users'], 'name'));
        $this->assertSame(['n' => 0, 'min' => 3, 'ok' => false], $data[1]['capacity']);
    }

    public function test_the_field_officer_cannot_manage_workflows(): void
    {
        $this->getJson('/api/request-types/list', $this->as($this->rehema))->assertForbidden();
        $this->postJson('/api/request-types/create', $this->payload(), $this->as($this->rehema))->assertForbidden();
    }
}
