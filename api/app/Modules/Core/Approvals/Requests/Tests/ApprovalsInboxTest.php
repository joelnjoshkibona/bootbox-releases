<?php

namespace App\Modules\Core\Approvals\Requests\Tests;

use App\Modules\Core\Approvals\ApprovalDelegations\ApprovalDelegationsModel;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use Tests\Support\WorksWithApprovals;
use Tests\TestCase;

/** The approvals inbox: Waiting for me, My requests, All / My locations, with counts, search, filters and sorts. */
class ApprovalsInboxTest extends TestCase
{
    use WorksWithApprovals;

    private RequestsModel $undo;

    private RequestsModel $claim;

    private RequestsModel $done;

    protected function setUp(): void
    {
        parent::setUp();
        // Mid-afternoon, so the backdated requests below stay on today's date whenever the suite runs.
        $this->travelTo(now()->setTime(15, 0));
        $this->setUpApprovals();
        $this->undo = $this->raised('Jobs.reopen', 'Wrong size');
        $this->claim = $this->raised('Claims.create', 'Generator fuel');
        $this->done = $this->raised('Budgets.edit', 'Typo');
        $this->postJson("/api/requests/{$this->done->uuid}/act", ['decision' => 'approve'], $this->as($this->amina))->assertOk();
        $this->undo->forceFill(['created_at' => now()->subHours(3)])->save();
        $this->claim->forceFill(['created_at' => now()->subHours(2)])->save();
        $this->done->forceFill(['created_at' => now()->subHour()])->save();
    }

    protected function tearDown(): void
    {
        $this->tearDownApprovals();
        parent::tearDown();
    }

    private function inbox($user, array $query = []): array
    {
        return $this->getJson('/api/requests/list?'.http_build_query($query), $this->as($user))->assertOk()->json('data');
    }

    public function test_waiting_lists_what_the_user_can_act_on_and_counts_beside_the_page(): void
    {
        $data = $this->inbox($this->amina, ['params' => ['scope' => 'waiting']]);

        $this->assertSame([$this->claim->number, $this->undo->number], array_column($data['data'], 'number'));
        $this->assertSame(['waiting' => 2, 'mine' => 0], $data['counts']);
        $this->assertTrue($data['see_all']);
        $this->assertSame(2, $data['meta']['total']);

        $row = $data['data'][0];
        $this->assertSame(['uuid', 'number', 'status', 'type', 'subject', 'requester', 'location', 'note', 'created_at', 'current_step', 'step_states', 'can_act'], array_keys($row));
        $this->assertSame(['uuid' => $this->type('Claims.create')->uuid, 'name' => 'Claim', 'code' => 'Claims.create', 'icon' => 'HandCoins'], $row['type']);
        $this->assertSame(['kind' => 'claim', 'ref' => 'CL-0412', 'label' => 'CL-0412 · Arusha Branch', 'id' => $this->branch->uuid, 'path' => null], $row['subject']);
        $this->assertSame(['current'], $row['step_states']);
        $this->assertTrue($row['can_act']);
    }

    public function test_a_delegate_sees_the_delegators_waiting_requests(): void
    {
        $this->assertSame(0, $this->inbox($this->omari, ['params' => ['scope' => 'waiting']])['counts']['waiting']);

        ApprovalDelegationsModel::query()->create([
            'delegator_user_id' => $this->amina->id, 'delegate_user_id' => $this->omari->id, 'valid_from' => now()->toDateString(),
            'valid_to' => now()->addDay()->toDateString(), 'status' => 'active', 'created_by_id' => $this->amina->id,
        ]);

        $this->assertSame(2, $this->inbox($this->omari, ['params' => ['scope' => 'waiting']])['counts']['waiting']);
    }

    public function test_mine_and_all_for_the_field_officer(): void
    {
        $mine = $this->inbox($this->rehema, ['params' => ['scope' => 'mine']]);
        $this->assertSame(['waiting' => 0, 'mine' => 3], $mine['counts']);
        $this->assertFalse($mine['see_all']);
        $this->assertCount(3, $mine['data']);
        $this->assertFalse($mine['data'][0]['can_act']);

        // Someone else's request at another location stays out of her "My locations".
        $branch = $this->makeBranch($this->org, 'Second branch');
        $other = $this->makeMember($this->org, 'viewer', [$this->fieldOfficer], $branch);
        $uuid = $this->postJson('/api/approvals/gate/requests', ['action' => 'Assets.count', 'subject_type' => 'count', 'subject_id' => $branch->uuid], $this->as($other))
            ->assertCreated()->json('data.uuid');
        $theirs = RequestsModel::withoutGlobalScopes()->where('uuid', $uuid)->firstOrFail();

        $all = array_column($this->inbox($this->rehema)['data'], 'uuid');
        $this->assertNotContains($theirs->uuid, $all);
        $this->assertCount(3, $all);
        $this->assertContains($theirs->uuid, array_column($this->inbox($this->amina)['data'], 'uuid'));
    }

    public function test_search_filters_and_sorts(): void
    {
        $search = fn ($term) => array_column($this->inbox($this->amina, ['filters' => ['search' => $term]])['data'], 'number');

        $this->assertSame([$this->undo->number], $search('J-1297'));
        $this->assertSame([$this->undo->number], $search($this->undo->number));
        $this->assertCount(3, $search('Rehema'));

        $byStatus = $this->inbox($this->amina, ['filters' => ['status' => ['operator' => 'in', 'value' => ['approved']]]]);
        $this->assertSame([$this->done->number], array_column($byStatus['data'], 'number'));

        $byType = $this->inbox($this->amina, ['filters' => ['type' => ['operator' => 'in', 'value' => [$this->type('Jobs.reopen')->uuid]]]]);
        $this->assertSame([$this->undo->number], array_column($byType['data'], 'number'));

        $this->assertCount(3, $this->inbox($this->amina, ['filters' => ['location' => ['operator' => 'eq', 'value' => $this->branch->uuid]]])['data']);
        $this->assertCount(3, $this->inbox($this->amina, ['filters' => ['requester' => ['operator' => 'in', 'value' => [$this->rehema->uuid]]]])['data']);
        $this->assertCount(0, $this->inbox($this->amina, ['filters' => ['requester' => ['operator' => 'in', 'value' => [$this->amina->uuid]]]])['data']);
        $this->assertCount(3, $this->inbox($this->amina, ['filters' => ['created_at' => ['operator' => 'eq', 'value' => now()->toDateString()]]])['data']);

        $this->assertSame([$this->undo->number, $this->claim->number, $this->done->number], array_column($this->inbox($this->amina, ['params' => ['sort' => 'created_at', 'order' => 'asc']])['data'], 'number'));
        $this->assertSame([$this->done->number, $this->claim->number, $this->undo->number], array_column($this->inbox($this->amina)['data'], 'number'));
        $keys = array_column($this->inbox($this->amina)['filterFields'], 'key');
        $this->assertSame(['search', 'status', 'type', 'location', 'requester', 'created_at'], $keys);
    }
}
