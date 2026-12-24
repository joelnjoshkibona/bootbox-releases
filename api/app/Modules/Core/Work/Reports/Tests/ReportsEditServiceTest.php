<?php

namespace App\Modules\Core\Work\Reports\Tests;

/**
 * No edit route -- a report's type/params describe a job that's already
 * queued/running/finished by the time a row exists (status/media_id are
 * entirely server-managed by GenerateReportJob), so there is nothing about
 * it a client should ever change after creation. See Routes/api.php's own
 * comment. test_edit_route_is_not_registered is the regression guard,
 * same convention as NotificationActionsDeleteServiceTest.
 */
class ReportsEditServiceTest extends ReportsTestCase
{
    public function test_edit_route_is_not_registered(): void
    {
        $fixture = $this->createReportFixture();

        $response = $this->putJson("/api/reports/{$fixture->uuid}/edit", []);

        $response->assertStatus(404);
    }
}
