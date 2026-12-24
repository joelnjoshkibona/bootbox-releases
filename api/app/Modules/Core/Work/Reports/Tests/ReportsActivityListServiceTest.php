<?php

namespace App\Modules\Core\Work\Reports\Tests;

class ReportsActivityListServiceTest extends ReportsTestCase
{
    public function test_can_view_report_activity_history(): void
    {
        $fixture = $this->createReportFixture();

        $response = $this->getJson("/api/reports/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
