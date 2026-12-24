<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations\Tests;

class ApprovalDelegationsActivityListServiceTest extends ApprovalDelegationsTestCase
{
    public function test_can_view_approval_delegation_activity_history(): void
    {
        $fixture = $this->createApprovalDelegationFixture();

        $response = $this->getJson("/api/approval-delegations/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
