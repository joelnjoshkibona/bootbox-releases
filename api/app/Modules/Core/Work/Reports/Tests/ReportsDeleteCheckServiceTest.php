<?php

namespace App\Modules\Core\Work\Reports\Tests;

class ReportsDeleteCheckServiceTest extends ReportsTestCase
{
    public function test_delete_check_reports_no_blocking_relationships(): void
    {
        $fixture = $this->createReportFixture();

        $response = $this->getJson("/api/reports/{$fixture->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', true);
    }
}
