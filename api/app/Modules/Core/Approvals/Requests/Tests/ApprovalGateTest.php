<?php

namespace App\Modules\Core\Approvals\Requests\Tests;

use App\Modules\Core\Approvals\Requests\Engine\ApprovalActions;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Tests\Support\GatedLocationAction;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * The generic approval gate (GET /approvals/gate, POST /approvals/gate/requests) with a test double: a product's own gated
 * actions arrive with their modules, so the engine is proven here on a location subject.
 */
class ApprovalGateTest extends TestCase
{
    use WorksInOrganizations;

    private LocationsModel $org;

    private LocationsModel $branch;

    private UsersModel $owner;

    private UsersModel $admin;

    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        ApprovalActions::register(GatedLocationAction::PERMISSION, GatedLocationAction::class);
        $this->org = $this->makeOrganization('Kilima Retail');
        $this->branch = $this->makeBranch($this->org, 'Arusha Branch');
        $this->owner = $this->makeMember($this->org, 'owner', [], null, ['name' => 'Amina Juma']);
        // The Owner's own actions never need approval, so the gate is used by an Admin.
        $this->admin = $this->makeMember($this->org, 'admin', [], null, ['name' => 'Omari Mwinyi']);
        $this->headers = $this->asMember($this->admin, $this->org);
    }

    protected function tearDown(): void
    {
        ApprovalActions::register(GatedLocationAction::PERMISSION, null);

        parent::tearDown();
    }

    private function gate(array $headers = [])
    {
        return $this->getJson('/api/approvals/gate?action='.GatedLocationAction::PERMISSION."&subject_type=location&subject_id={$this->branch->uuid}", $headers ?: $this->headers);
    }

    private function send(string $note = 'Please')
    {
        return $this->postJson('/api/approvals/gate/requests', ['action' => GatedLocationAction::PERMISSION, 'subject_type' => 'location', 'subject_id' => $this->branch->uuid, 'note' => $note], $this->headers);
    }

    private function activateWorkflow(?LocationsModel $org = null): RequestTypesModel
    {
        return CurrentOrganization::instance()->run($org ?? $this->org, function () {
            $type = RequestTypesModel::query()->create([
                'code' => GatedLocationAction::CODE, 'name' => 'Deactivate a location', 'requires_approval' => true,
                'status_id' => StatusesModel::ACTIVE, 'created_by_id' => UsersModel::SYSTEM,
            ]);
            RequestTypeStepsModel::query()->create([
                'request_type_id' => $type->id, 'step_no' => 1, 'approver_role_ids' => [], 'approver_permission_ids' => [],
                'approver_user_ids' => [$this->owner->id], 'approver_combinator' => 'or', 'required_approvals' => 1, 'created_by_id' => UsersModel::SYSTEM,
            ]);

            return $type;
        });
    }

    public function test_without_a_workflow_the_action_runs_directly(): void
    {
        $this->gate()->assertOk()->assertJsonPath('data.needed', false)->assertJsonPath('data.open', null);
    }

    public function test_an_unknown_action_or_the_wrong_subject_type_is_refused(): void
    {
        $this->getJson("/api/approvals/gate?action=Nothing.here&subject_type=location&subject_id={$this->branch->uuid}", $this->headers)->assertStatus(422);
        $this->getJson('/api/approvals/gate?action='.GatedLocationAction::PERMISSION."&subject_type=task&subject_id={$this->branch->uuid}", $this->headers)->assertStatus(422);
    }

    public function test_an_active_workflow_needs_approval_and_previews_the_route(): void
    {
        $this->activateWorkflow();

        $data = $this->gate()->assertOk()->json('data');

        $this->assertTrue($data['needed']);
        $this->assertSame('Deactivate a location', $data['preview']['typeName']);
        $this->assertSame('MapPinOff', $data['preview']['icon']);
        $this->assertSame('Arusha Branch', $data['preview']['location']);
        $this->assertSame(['Amina Juma'], $data['preview']['steps'][0]['users']);
    }

    public function test_another_organizations_workflow_does_not_gate_this_one(): void
    {
        $this->activateWorkflow($this->makeOrganization('Another organization'));

        $this->gate()->assertJsonPath('data.needed', false);
    }

    public function test_sending_a_request_creates_it_once_and_the_gate_reports_it(): void
    {
        $this->activateWorkflow();

        $request = $this->send('Closing for renovation')->assertCreated()->json('data');

        $this->assertStringStartsWith('RQ-', $request['number']);
        $this->assertSame('Deactivate a location', $request['typeName']);
        $this->assertSame('Arusha Branch', $request['subjectLabel']);
        $this->assertSame('current', $request['steps'][0]['state']);

        $row = RequestsModel::withoutGlobalScopes()->where('uuid', $request['id'])->first();
        $this->assertSame(LocationsModel::class, $row->subject_type);
        $this->assertSame($this->branch->id, (int) $row->subject_id);
        $this->assertSame($this->org->id, (int) $row->organization_id);
        $this->assertSame('Closing for renovation', $row->reason);

        $this->gate()->assertJsonPath('data.open.number', $request['number']);
        $this->send('Again')->assertStatus(409)->assertJsonPath('data.number', $request['number']);
        $this->assertSame(1, RequestsModel::withoutGlobalScopes()->where('subject_id', $this->branch->id)->count());
    }

    public function test_a_location_only_workflow_skips_subjects_without_a_location(): void
    {
        $type = $this->activateWorkflow();
        $type->update(['scope' => RequestTypesModel::SCOPE_LOCATION]);

        $this->gate()->assertJsonPath('data.needed', true); // a location is its own location
    }

    public function test_a_member_without_the_permission_cannot_use_the_gate(): void
    {
        $this->activateWorkflow();
        $viewer = $this->makeMember($this->org, 'viewer');

        $this->gate($this->asMember($viewer, $this->org))->assertForbidden();
    }
}
