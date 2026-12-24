<?php

namespace App\Modules\Core\Work\Reports\Tests;

class ReportsListServiceTest extends ReportsTestCase
{
    public function test_can_list_reports(): void
    {
        $f1 = $this->createReportFixture();
        $f2 = $this->createReportFixture();
        $f3 = $this->createReportFixture();

        $response = $this->getJson('/api/reports/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_cannot_list_reports_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/reports/list');

        $response->assertStatus(403);
    }

    public function test_cannot_bulk_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/reports/bulk-action', []);

        $response->assertStatus(403);
    }
}
