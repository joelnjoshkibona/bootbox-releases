<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations\Tests;

use App\Modules\Kernel\Users\Users\UsersModel;

class ApprovalDelegationsListServiceTest extends ApprovalDelegationsTestCase
{
    public function test_can_list_approval_delegations(): void
    {
        $f1 = $this->createApprovalDelegationFixture(['delegator_user_id' => UsersModel::DEVELOPER]); // a member sees the delegations they gave or hold
        $f2 = $this->createApprovalDelegationFixture(['delegator_user_id' => UsersModel::DEVELOPER]); // a member sees the delegations they gave or hold
        $f3 = $this->createApprovalDelegationFixture(['delegator_user_id' => UsersModel::DEVELOPER]); // a member sees the delegations they gave or hold

        $response = $this->getJson('/api/approval-delegations/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_can_filter_approval_delegations_list_by_state(): void
    {
        $mine = ['delegator_user_id' => (int) UsersModel::DEVELOPER, 'status' => 'active'];
        $active = $this->createApprovalDelegationFixture($mine + ['valid_from' => now()->subDay()->toDateString(), 'valid_to' => now()->addDay()->toDateString()]);
        $expired = $this->createApprovalDelegationFixture($mine + ['valid_from' => now()->subDays(9)->toDateString(), 'valid_to' => now()->subDays(2)->toDateString()]);

        $response = $this->getJson('/api/approval-delegations/list?'.http_build_query([
            'filters' => [
                'state' => ['operator' => 'in', 'value' => ['active']],
            ],
        ]));

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $values = collect($response->json('data.data'))->pluck('uuid');
        $this->assertTrue($values->contains($active->uuid));
        $this->assertFalse($values->contains($expired->uuid));
    }

    public function test_cannot_list_approval_delegations_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/approval-delegations/list');

        $response->assertStatus(403);
    }

    public function test_delegations_have_no_generated_side_routes(): void
    {
        $fixture = $this->createApprovalDelegationFixture();

        $this->postJson('/api/approval-delegations/bulk-action', [])->assertNotFound();
        $this->getJson("/api/approval-delegations/{$fixture->uuid}/request-approvals/list")->assertNotFound();
    }
}
