<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations\Tests;

class ApprovalDelegationsDeleteServiceTest extends ApprovalDelegationsTestCase
{
    public function test_can_delete_approval_delegation(): void
    {
        $fixture = $this->createApprovalDelegationFixture();

        $response = $this->deleteJson("/api/approval-delegations/{$fixture->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSoftDeleted('approval_delegations', ['id' => $fixture->id]);
    }

    public function test_cannot_delete_approval_delegation_without_permission(): void
    {
        $fixture = $this->createApprovalDelegationFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->deleteJson("/api/approval-delegations/{$fixture->uuid}/delete");

        $response->assertStatus(403);
    }
}
