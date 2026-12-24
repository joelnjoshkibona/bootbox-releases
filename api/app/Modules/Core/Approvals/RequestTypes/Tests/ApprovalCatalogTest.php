<?php

namespace App\Modules\Core\Approvals\RequestTypes\Tests;

use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Core\Approvals\RequestTypes\Services\RequestTypesCatalog;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ApprovalDoubles\SampleActionDouble;
use Tests\Support\WorksWithApprovals;
use Tests\TestCase;

/**
 * Every organization gets a workflow for each approval-gated action the modules declare (here the seven samples), the
 * Owner's own actions never wait, and each action can be raised through the gate, approved and its effect run.
 */
class ApprovalCatalogTest extends TestCase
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

    public function test_a_new_organization_gets_the_seven_workflows_switched_on(): void
    {
        $user = $this->amina;
        Sanctum::actingAs($user);
        $this->postJson('/api/organizations/create', ['name' => 'Duka la Pili', 'slug' => 'duka-la-pili'])->assertSuccessful();
        $organizationId = Organizations::findBySlug('duka-la-pili')->id;

        $types = RequestTypesModel::withoutGlobalScopes()->where('organization_id', $organizationId)->whereIn('code', array_keys(SampleActionDouble::SAMPLES))->orderBy('id')->get(); // the product's own gated actions get theirs too
        $this->assertSame(array_keys(SampleActionDouble::SAMPLES), $types->pluck('code')->all());
        $this->assertSame(['Reopen job', 'Budget change', 'Asset adjustment', 'Count gap', 'Claim', 'Transfer', 'Visit check'], $types->pluck('name')->all());
        foreach ($types as $type) {
            $this->assertSame('1', (string) $type->status_id);
            $this->assertSame(['in_app', 'push', 'sms'], $type->notify_settings['channels']);
            $this->assertSame(24, $type->notify_settings['remind_hours']);
            $this->assertSame(3, $type->notify_settings['remind_max']);
            $step = RequestTypeStepsModel::query()->where('request_type_id', $type->id)->sole();
            $this->assertSame('The owner', $step->name);
            $this->assertSame([MainRoles::sharedIdFor('owner')], $step->approver_role_ids);
            $this->assertSame(1, $step->required_approvals);
        }
    }

    public function test_the_backfill_is_idempotent_and_does_not_bring_back_a_deleted_workflow(): void
    {
        $this->assertSame(7, RequestTypesModel::query()->whereIn('code', array_keys(SampleActionDouble::SAMPLES))->count());
        $this->type('Assets.count')->delete();

        Artisan::call('approvals:ensure-request-types');
        $this->artisan('approvals:ensure-request-types')->assertExitCode(0);

        $this->assertSame(6, RequestTypesModel::query()->whereIn('code', array_keys(SampleActionDouble::SAMPLES))->count());
        $this->assertSame(0, CurrentOrganization::instance()->run($this->org, fn () => RequestTypesCatalog::ensure()));
    }

    public function test_the_system_seed_backfills_organizations_made_before_phase_3(): void
    {
        RequestTypesModel::withoutGlobalScopes()->where('organization_id', $this->org->id)->forceDelete();

        $this->assertGreaterThanOrEqual(1, RequestTypesCatalog::ensureEverywhere());
        $this->assertSame(7, RequestTypesModel::withoutGlobalScopes()->where('organization_id', $this->org->id)->whereIn('code', array_keys(SampleActionDouble::SAMPLES))->count());
    }

    public function test_the_owners_own_actions_never_need_approval(): void
    {
        $query = '/api/approvals/gate?action=Jobs.reopen&subject_type=job&subject_id='.$this->branch->uuid;

        $this->getJson($query, $this->as($this->amina))->assertOk()->assertJsonPath('data.needed', false);
        $this->getJson($query, $this->as($this->rehema))->assertOk()->assertJsonPath('data.needed', true)
            ->assertJsonPath('data.preview.typeName', 'Reopen job')
            ->assertJsonPath('data.preview.steps.0.name', 'The owner')
            ->assertJsonPath('data.preview.steps.0.users', ['Amina Juma']);
    }

    public function test_each_action_is_raised_by_the_field_officer_approved_by_the_owner_and_its_effect_runs(): void
    {
        foreach (SampleActionDouble::SAMPLES as $code => [$name, $icon, $effect, $kind]) {
            $raised = $this->raise($code, 'Please, '.$name)->assertCreated()
                ->assertJsonPath('data.type.code', $code)
                ->assertJsonPath('data.type.icon', $icon)
                ->assertJsonPath('data.type.effect', $effect)
                ->assertJsonPath('data.subject.kind', $kind)
                ->assertJsonPath('data.status', 'submitted')
                ->assertJsonPath('data.requester.name', 'Rehema Mrema')
                ->assertJsonPath('data.location.name', 'Arusha Branch')
                ->assertJsonPath('data.steps.0.rule', 'Any 1: Owner (main role)')
                ->assertJsonPath('data.steps.0.users.0.why', 'Owner (main role)');
            $uuid = $raised->json('data.uuid');
            $number = $raised->json('data.number');

            $this->getJson("/api/requests/{$uuid}/view", $this->as($this->amina))->assertOk()->assertJsonPath('data.acting_for', ['self' => true]);
            $this->postJson("/api/requests/{$uuid}/act", ['decision' => 'approve'], $this->as($this->amina))->assertOk()
                ->assertJsonPath('data.status', 'approved')
                ->assertJsonPath('data.current_step', 1);

            $this->assertContains([$code, 'approved', $number], SampleActionDouble::$ran);
        }
        $this->assertCount(7, SampleActionDouble::$ran);
    }

    public function test_a_rejection_runs_the_actions_undo(): void
    {
        $request = $this->raised('Assets.transfer');

        $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'reject'], $this->as($this->amina))->assertStatus(422);
        $this->postJson("/api/requests/{$request->uuid}/act", ['decision' => 'reject', 'comment' => 'Not today.'], $this->as($this->amina))->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.steps.0.state', 'rejected')
            ->assertJsonPath('data.steps.0.decisions.0.comment', 'Not today.');

        $this->assertSame([['Assets.transfer', 'rejected', $request->number]], SampleActionDouble::$ran);
    }

    public function test_a_second_open_request_for_the_same_record_is_refused(): void
    {
        $first = $this->raised('Jobs.reopen');

        $this->raise('Jobs.reopen')->assertStatus(409)->assertJsonPath('data.number', $first->number);
    }
}
