<?php

namespace App\Modules\Core\Work\Reports\Tests;

class ReportsViewServiceTest extends ReportsTestCase
{
    public function test_can_view_report(): void
    {
        $fixture = $this->createReportFixture();

        $response = $this->getJson("/api/reports/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $fixture->uuid)
            ->assertJsonPath('data.type', $fixture->type);
    }

    public function test_cannot_view_report_without_permission(): void
    {
        $fixture = $this->createReportFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/reports/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
