<?php

namespace App\Modules\Core\Approvals\RequestItems\Tests;

class RequestItemsDeleteCheckServiceTest extends RequestItemsTestCase
{
    public function test_delete_check_reports_no_blocking_relationships(): void
    {
        $fixture = $this->createRequestItemFixture();

        $response = $this->getJson("/api/request-items/{$fixture->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', true);
    }
}
