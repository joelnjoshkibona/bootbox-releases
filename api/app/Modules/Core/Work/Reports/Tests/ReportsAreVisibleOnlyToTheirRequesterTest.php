<?php

namespace App\Modules\Core\Work\Reports\Tests;

use App\Modules\Core\Work\Reports\ReportsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * A generated report (a user-activity or access CSV) belongs to whoever requested it. The Reports
 * list already showed only your own, but view, download and delete looked a report up by uuid
 * alone, so anyone with Reports.view who had another user's uuid could read or download it.
 */
class ReportsAreVisibleOnlyToTheirRequesterTest extends TestCase
{
    private function someoneElsesReport(): ReportsModel
    {
        return ReportsModel::factory()->create([
            'requested_by_id' => UsersModel::factory()->create()->id,
            'status' => 'completed',
        ]);
    }

    public function test_another_users_report_cannot_be_viewed_downloaded_or_deleted(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
        $report = $this->someoneElsesReport();

        $this->getJson("/api/reports/{$report->uuid}/view")->assertNotFound();
        $this->getJson("/api/reports/{$report->uuid}/download")->assertNotFound();
        $this->deleteJson("/api/reports/{$report->uuid}/delete")->assertNotFound();

        $this->assertNotSoftDeleted('reports', ['id' => $report->id]);
    }

    public function test_your_own_report_can_still_be_viewed_and_deleted(): void
    {
        $this->needsModule('Reports');
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
        $report = ReportsModel::factory()->create(['requested_by_id' => UsersModel::DEVELOPER, 'status' => 'completed']);

        $this->getJson("/api/reports/{$report->uuid}/view")->assertOk();
        $this->deleteJson("/api/reports/{$report->uuid}/delete")->assertOk();
    }
}
