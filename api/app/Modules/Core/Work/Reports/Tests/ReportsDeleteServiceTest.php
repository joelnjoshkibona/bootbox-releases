<?php

namespace App\Modules\Core\Work\Reports\Tests;

class ReportsDeleteServiceTest extends ReportsTestCase
{
    public function test_can_delete_report(): void
    {
        $fixture = $this->createReportFixture();

        $response = $this->deleteJson("/api/reports/{$fixture->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSoftDeleted('reports', ['id' => $fixture->id]);
    }

    public function test_cannot_delete_report_without_permission(): void
    {
        $fixture = $this->createReportFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->deleteJson("/api/reports/{$fixture->uuid}/delete");

        $response->assertStatus(403);
    }
}
