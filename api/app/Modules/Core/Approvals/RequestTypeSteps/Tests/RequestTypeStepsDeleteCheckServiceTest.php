<?php

namespace App\Modules\Core\Approvals\RequestTypeSteps\Tests;

class RequestTypeStepsDeleteCheckServiceTest extends RequestTypeStepsTestCase
{
    public function test_delete_check_reports_no_blocking_relationships(): void
    {
        $fixture = $this->createRequestTypeStepFixture();

        $response = $this->getJson("/api/request-type-steps/{$fixture->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', true);
    }
}
