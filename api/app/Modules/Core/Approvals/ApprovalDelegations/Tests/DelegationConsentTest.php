<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations\Tests;

use App\Modules\Core\Approvals\ApprovalDelegations\ApprovalDelegationsModel;
use App\Modules\Core\Approvals\ApprovalDelegations\Delegations;
use App\Modules\Core\Approvals\ApprovalDelegations\DelegationSource;
use App\Modules\Core\Approvals\ApprovalDelegations\IsDelegationSource;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalEngine;
use App\Platform\Actions\ActionJournal;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\WorksWithApprovals;
use Tests\TestCase;

/** A leave, as a product's module would be: its delegations count while it is approved, and end when it is deleted. */
class ConsentTestLeave extends BaseModel implements DelegationSource
{
    use IsDelegationSource, SoftDeletes;

    protected $table = 'consent_test_leaves';

    public function stillHolds(): bool
    {
        return $this->status === 'approved';
    }

    public function delegationLabel(): string
    {
        return 'Leave '.$this->starts.' to '.$this->ends;
    }
}

/**
 * a delegation is asked, not imposed: only the delegate answers, once, while it is not over; only an accepted one
 * counts; either side ends it; the delegate is told and the delegator learns the answer. One a module opens names its
 * source, counts only while the source holds, and ends when the source is deleted.
 */
class DelegationConsentTest extends TestCase
{
    use WorksWithApprovals;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpApprovals();
        Schema::create('consent_test_leaves', function (Blueprint $t) {
            $t->id();
            $t->uuid()->nullable();
            $t->foreignId('organization_id')->nullable();
            $t->string('status');
            $t->date('starts');
            $t->date('ends');
            $t->unsignedInteger('version')->default(1);
            $t->foreignId('created_by_id')->nullable();
            $t->foreignId('updated_by_id')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('consent_test_leaves');
        $this->tearDownApprovals();
        parent::tearDown();
    }

    private function ask(): array
    {
        return $this->postJson('/api/approval-delegations/create', ['to_uuid' => $this->omari->uuid, 'ends' => now()->addDays(3)->toDateString()], $this->as($this->amina))->assertCreated()->json('data');
    }

    private function counted(): array
    {
        return ApprovalEngine::delegatesOf((int) $this->amina->id, null);
    }

    private function inbox(int $userId): array
    {
        return DB::table('notifications')->where('recipient_user_id', $userId)->where('channel', 'inapp')->orderBy('id')->pluck('subject')->all();
    }

    public function test_only_the_delegate_answers_once_and_only_an_accepted_one_counts(): void
    {
        $row = $this->ask();
        $this->assertSame([], $this->counted()); // asked: not yet
        $this->assertSame(['Amina Juma asks you to stand in'], $this->inbox((int) $this->omari->id));

        // the delegate sees it first in theirs, answerable; the delegator sees it there, not answerable
        $mine = $this->getJson('/api/approval-delegations/mine', $this->as($this->omari))->assertOk()->json('data');
        $this->assertSame(1, $mine['asked']);
        $this->assertTrue($mine['data'][0]['can_answer']);
        $this->assertFalse($this->getJson('/api/approval-delegations/mine', $this->as($this->amina))->json('data.data.0.can_answer'));

        $this->postJson("/api/approval-delegations/{$row['uuid']}/accept", [], $this->as($this->amina))->assertForbidden();
        $this->postJson("/api/approval-delegations/{$row['uuid']}/accept", [], $this->as($this->rehema))->assertNotFound();
        $this->postJson("/api/approval-delegations/{$row['uuid']}/accept", [], $this->as($this->omari))->assertOk()->assertJsonPath('data.state', 'active');
        $this->assertSame([(int) $this->omari->id], $this->counted());
        $this->assertSame(['Omari Mwinyi accepted your delegation'], $this->inbox((int) $this->amina->id));

        $this->postJson("/api/approval-delegations/{$row['uuid']}/decline", [], $this->as($this->omari))->assertStatus(422)->assertJsonPath('errors.status', ['It was answered already.']);

        // ended by the delegate: it stops counting, and the delegator is told
        $this->postJson("/api/approval-delegations/{$row['uuid']}/end", [], $this->as($this->omari))->assertOk()->assertJsonPath('data.state', 'expired');
        $this->assertSame([], $this->counted());
        $this->assertSame('Omari Mwinyi ended your delegation', $this->inbox((int) $this->amina->id)[1]);
    }

    public function test_a_declined_one_never_counts_and_an_old_active_one_still_does(): void
    {
        $row = $this->ask();
        $this->postJson("/api/approval-delegations/{$row['uuid']}/decline", [], $this->as($this->omari))->assertOk()->assertJsonPath('data.state', 'declined')->assertJsonPath('data.can_end', false);
        $this->assertSame([], $this->counted());
        $this->assertSame(['Omari Mwinyi declined your delegation'], $this->inbox((int) $this->amina->id));

        // made before delegations needed consent (status active): counts as accepted
        ApprovalDelegationsModel::query()->create(['delegator_user_id' => $this->amina->id, 'delegate_user_id' => $this->rehema->id, 'valid_from' => now()->toDateString(),
            'valid_to' => now()->addDay()->toDateString(), 'status' => ApprovalDelegationsModel::STATUS_ACTIVE, 'created_by_id' => $this->amina->id]);
        $this->assertSame([(int) $this->rehema->id], $this->counted());
    }

    public function test_one_a_source_opened_counts_while_the_source_holds_and_ends_with_it(): void
    {
        $leave = ConsentTestLeave::query()->create(['status' => 'approved', 'starts' => now()->toDateString(), 'ends' => now()->addDays(2)->toDateString(), 'organization_id' => $this->org->id]);
        $d = Delegations::open((int) $this->amina->id, (int) $this->omari->id, now()->toDateString(), now()->addDays(2)->toDateString(), $leave, actingAs: true);
        $this->assertNotNull($d);
        $this->assertSame('requested', $d->status);
        $row = $this->getJson("/api/approval-delegations/{$d->uuid}/view", $this->as($this->amina))->assertOk()->json('data');
        $this->assertSame(['type' => 'ConsentTestLeave', 'label' => $leave->delegationLabel()], $row['source']);
        $this->assertTrue($row['acting_as']);
        // opened by its source: changed there, not here
        $this->putJson("/api/approval-delegations/{$d->uuid}/edit", ['to_uuid' => $this->omari->uuid, 'ends' => now()->addDays(5)->toDateString()], $this->as($this->amina))->assertStatus(422);

        $this->postJson("/api/approval-delegations/{$d->uuid}/accept", [], $this->as($this->omari))->assertOk();
        $this->assertSame([(int) $this->omari->id], $this->counted());

        $leave->update(['status' => 'withdrawn']); // no longer holds: stops counting, reads expired
        $this->assertSame([], $this->counted());
        $this->assertSame('expired', $this->getJson("/api/approval-delegations/{$d->uuid}/view", $this->as($this->amina))->json('data.state'));

        $leave->update(['status' => 'approved']);
        $this->assertSame([(int) $this->omari->id], $this->counted());
        $leave->delete(); // deleted: ended for good
        $this->assertSame(ApprovalDelegationsModel::STATUS_ENDED, $d->fresh()->status);
        $this->assertSame([], $this->counted());
    }

    public function test_opening_one_never_fails_the_caller(): void
    {
        $this->assertNull(Delegations::open((int) $this->amina->id, (int) $this->amina->id, now()->toDateString(), now()->addDay()->toDateString()));
        $this->assertNull(Delegations::open((int) $this->amina->id, (int) $this->omari->id, now()->addDay()->toDateString(), now()->toDateString()));
        $outsider = $this->makeMember($this->makeOrganization('Another organization'), 'owner');
        $this->assertNull(Delegations::open((int) $this->amina->id, (int) $outsider->id, now()->toDateString(), now()->addDay()->toDateString()));
    }

    public function test_reversing_the_action_that_opened_it_removes_it_even_after_it_was_accepted(): void
    {
        $leave = ConsentTestLeave::query()->create(['status' => 'submitted', 'starts' => now()->toDateString(), 'ends' => now()->addDays(2)->toDateString(), 'organization_id' => $this->org->id]);
        $run = DB::transaction(fn () => ActionJournal::record('Leaves', 'approve', $leave, function () use ($leave) {
            $leave->update(['status' => 'approved']);
            Delegations::open((int) $this->amina->id, (int) $this->omari->id, now()->toDateString(), now()->addDays(2)->toDateString(), $leave);
        }));
        $d = ApprovalDelegationsModel::query()->where('source_id', $leave->id)->firstOrFail();
        $this->postJson("/api/approval-delegations/{$d->uuid}/accept", [], $this->as($this->omari))->assertOk();
        $this->assertSame([(int) $this->omari->id], $this->counted());

        DB::transaction(fn () => ActionJournal::record('Leaves', 'withdraw', $leave, fn () => ActionJournal::replay($run)));
        $this->assertSame('submitted', $leave->fresh()->status);
        $this->assertNotNull(ApprovalDelegationsModel::query()->withTrashed()->find($d->id)->deleted_at);
        $this->assertSame([], $this->counted());
    }
}
