<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations\Tests;

use Tests\Support\WorksWithApprovals;
use Tests\TestCase;

/** Approvals › Delegations: create (self only unless Owner/Admin), several types, computed state, list, end; asked, then accepted. */
class ApprovalDelegationsFlowTest extends TestCase
{
    use WorksWithApprovals;

    private $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpApprovals();
        $this->editor = $this->makeMember($this->org, 'editor', [], $this->branch, ['name' => 'Hamisi Swai']);
    }

    protected function tearDown(): void
    {
        $this->tearDownApprovals();
        parent::tearDown();
    }

    private function create($as, array $data)
    {
        return $this->postJson('/api/approval-delegations/create', $data, $this->as($as));
    }

    /** the delegate accepts it; the row as they see it. */
    private function accept(array $row, $delegate): array
    {
        return $this->postJson("/api/approval-delegations/{$row['uuid']}/accept", [], $this->as($delegate))->assertOk()->json('data');
    }

    public function test_the_owner_delegates_some_types_and_the_row_has_the_contract_shape(): void
    {
        $row = $this->create($this->amina, [
            'to_uuid' => $this->omari->uuid,
            'type_uuids' => [$this->type('Jobs.reopen')->uuid, $this->type('Budgets.edit')->uuid],
            'starts' => now()->subDay()->toDateString(), 'ends' => now()->addDays(4)->toDateString(), 'reason' => 'Buying trip to Arusha',
        ])->assertCreated()->json('data');

        $this->assertSame(['uuid', 'from', 'to', 'types', 'starts', 'ends', 'reason', 'state', 'can_end', 'can_answer', 'source', 'acting_as'], array_keys($row));
        $this->assertSame(['uuid' => $this->amina->uuid, 'name' => 'Amina Juma', 'initials' => 'AJ'], $row['from']);
        $this->assertSame('Omari Mwinyi', $row['to']['name']);
        $this->assertSame(['Budget change', 'Reopen job'], array_column($row['types'], 'name'));
        $this->assertSame('requested', $row['state']); // asked, not imposed
        $this->assertTrue($row['can_end']);
        $this->assertFalse($row['can_answer']); // the delegator does not answer it
        $this->assertSame('active', $this->accept($row, $this->omari)['state']);
    }

    public function test_only_the_owner_or_an_admin_delegates_for_someone_else(): void
    {
        $data = ['from_uuid' => $this->amina->uuid, 'to_uuid' => $this->omari->uuid, 'ends' => now()->addDay()->toDateString()];

        $this->create($this->editor, $data)->assertStatus(422)->assertJsonValidationErrors(['from_uuid']);
        $this->create($this->omari, ['from_uuid' => $this->amina->uuid, 'to_uuid' => $this->editor->uuid, 'ends' => now()->addDay()->toDateString()])
            ->assertCreated()->assertJsonPath('data.from.name', 'Amina Juma')->assertJsonPath('data.types', []);
        $this->create($this->editor, ['to_uuid' => $this->omari->uuid, 'ends' => now()->addDay()->toDateString()])
            ->assertCreated()->assertJsonPath('data.from.name', 'Hamisi Swai');
    }

    public function test_the_contract_messages(): void
    {
        $this->create($this->amina, ['to_uuid' => $this->amina->uuid, 'ends' => now()->addDay()->toDateString()])
            ->assertStatus(422)->assertJsonPath('errors.to_uuid', ['Pick someone else.']);
        $this->create($this->amina, ['to_uuid' => $this->omari->uuid, 'starts' => now()->toDateString(), 'ends' => now()->subDay()->toDateString()])
            ->assertStatus(422)->assertJsonPath('errors.ends', ['Ends before it starts.']);
        $this->create($this->amina, [])->assertStatus(422)->assertJsonValidationErrors(['to_uuid', 'ends']);
        $outsider = $this->makeMember($this->makeOrganization('Another organization'), 'owner');
        $this->create($this->amina, ['to_uuid' => $outsider->uuid, 'ends' => now()->addDay()->toDateString()])->assertStatus(422)->assertJsonValidationErrors(['to_uuid']);
    }

    public function test_state_filter_visibility_and_end(): void
    {
        $active = $this->accept($this->create($this->amina, ['to_uuid' => $this->omari->uuid, 'starts' => now()->subDay()->toDateString(), 'ends' => now()->addDays(4)->toDateString(), 'reason' => 'Buying trip to Arusha'])->json('data'), $this->omari);
        $upcoming = $this->accept($this->create($this->amina, ['to_uuid' => $this->omari->uuid, 'starts' => now()->addDays(10)->toDateString(), 'ends' => now()->addDays(12)->toDateString()])->json('data'), $this->omari);
        $expired = $this->create($this->amina, ['to_uuid' => $this->omari->uuid, 'starts' => now()->subDays(52)->toDateString(), 'ends' => now()->subDays(45)->toDateString(), 'reason' => 'Family wedding in Moshi'])->json('data');
        $this->assertSame(['active', 'upcoming', 'expired'], [$active['state'], $upcoming['state'], $expired['state']]);
        $this->assertFalse($expired['can_end']);

        $list = fn ($as, array $q = []) => $this->getJson('/api/approval-delegations/list?'.http_build_query($q), $this->as($as))->assertOk()->json('data.data');
        $this->assertSame([$upcoming['uuid'], $active['uuid'], $expired['uuid']], array_column($list($this->amina), 'uuid'));
        $this->assertSame([$expired['uuid'], $active['uuid'], $upcoming['uuid']], array_column($list($this->amina, ['params' => ['sort' => 'ends', 'order' => 'asc']]), 'uuid'));
        $this->assertSame([$upcoming['uuid'], $active['uuid']], array_column($list($this->amina, ['filters' => ['state' => ['operator' => 'in', 'value' => ['active', 'upcoming']]]]), 'uuid'));
        $this->assertSame([$expired['uuid']], array_column($list($this->amina, ['filters' => ['search' => 'Moshi']]), 'uuid'));
        $this->assertCount(3, $list($this->amina, ['filters' => ['from' => ['operator' => 'in', 'value' => [$this->amina->uuid]], 'search' => 'Omari']]));
        $this->assertSame([], $list($this->editor));
        $this->assertCount(3, $list($this->omari));

        // The delegate is not the delegator: Omari is an Admin, so he may end it; the editor cannot see it at all.
        $this->postJson("/api/approval-delegations/{$active['uuid']}/end", [], $this->as($this->editor))->assertNotFound();
        $ended = $this->postJson("/api/approval-delegations/{$active['uuid']}/end", [], $this->as($this->amina))->assertOk()->json('data');
        $this->assertSame('expired', $ended['state']);
        $this->assertSame(now()->subDay()->toDateString(), $ended['ends']);
        $this->assertFalse($ended['can_end']);
    }

    public function test_either_side_ends_it_and_only_the_delegator_or_an_admin_changes_it(): void
    {
        $row = $this->create($this->editor, ['to_uuid' => $this->rehema->uuid, 'ends' => now()->addDays(3)->toDateString()])->assertCreated()->json('data');
        $this->postJson("/api/approval-delegations/{$row['uuid']}/end", [], $this->as($this->editor))->assertOk()->assertJsonPath('data.state', 'expired');

        // the delegate may end it too, but not change it
        $row = $this->accept($this->create($this->editor, ['to_uuid' => $this->rehema->uuid, 'ends' => now()->addDays(3)->toDateString()])->json('data'), $this->rehema);
        $this->putJson("/api/approval-delegations/{$row['uuid']}/edit", ['to_uuid' => $this->rehema->uuid, 'ends' => now()->addDays(9)->toDateString()], $this->as($this->rehema))->assertForbidden();
        $this->postJson("/api/approval-delegations/{$row['uuid']}/end", [], $this->as($this->rehema))->assertOk()->assertJsonPath('data.state', 'expired');
    }
}
