<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations\Tests;

use App\Modules\Core\Approvals\RequestApprovals\RequestApprovalsModel;

class ApprovalDelegationsDeleteCheckServiceTest extends ApprovalDelegationsTestCase
{
    public function test_delete_check_reports_blocking_relationship_when_a_dependent_record_exists(): void
    {
        $fixture = $this->createApprovalDelegationFixture();
        RequestApprovalsModel::factory()->create(['approval_delegation_id' => $fixture->id]);

        $response = $this->getJson("/api/approval-delegations/{$fixture->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', false);
    }
}
