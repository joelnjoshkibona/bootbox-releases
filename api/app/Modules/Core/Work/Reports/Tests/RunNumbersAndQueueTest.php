<?php

namespace App\Modules\Core\Work\Reports\Tests;

use App\Modules\Core\Work\Reports\Jobs\GenerateReportJob;
use App\Modules\Core\Work\Reports\ReportsModel;
use App\Modules\Kernel\System\Queue\QueueRunRowModel;
use App\Modules\Kernel\System\Queue\Services\QueueRunPresenter;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\WorksInOrganizations;

/**
 * A run has a number (JOB-0041) on its page and in My exports and reports; Queue opens a report run's page, where
 * whoever sees the Queue reads anyone's run and its file, but only its requester cancels it or runs it again.
 */
class RunNumbersAndQueueTest extends ReportsTestCase
{
    use WorksInOrganizations;

    private function runFor(int $userId): ReportsModel
    {
        return ReportsModel::create(['type' => 'view', 'params' => ['report' => 'files', 'report_name' => 'Files'], 'status' => 'pending', 'requested_by_id' => $userId, 'created_by_id' => $userId])->fresh();
    }

    public function test_a_run_is_numbered_by_its_id_on_its_page_and_in_my_runs(): void
    {
        $run = $this->runFor(UsersModel::DEVELOPER);
        $page = $this->getJson("/api/reports/runs/{$run->uuid}")->assertOk()->json('data');
        $this->assertSame('JOB-'.str_pad((string) $run->id, 4, '0', STR_PAD_LEFT), $page['number']);
        $this->assertTrue($page['mine']);
        $this->assertSame('JOB-12345', (new ReportsModel)->forceFill(['id' => 12345])->number()); // more digits once there are more runs
        $this->assertContains($page['number'], array_column($this->getJson('/api/reports/runs?tab=running')->assertOk()->json('data.data'), 'number'));
    }

    public function test_queue_sees_anyones_run_read_only_and_a_member_sees_only_their_own(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $member = $this->makeMember($org, 'editor');
        $theirs = $this->runFor($member->id);
        $mine = $this->runFor(UsersModel::DEVELOPER);

        // the developer sees the Queue: the member's run opens, read only; canceling it is not theirs to do
        $page = $this->getJson("/api/reports/runs/{$theirs->uuid}")->assertOk()->json('data');
        $this->assertFalse($page['mine']);
        $this->postJson("/api/reports/runs/{$theirs->uuid}/cancel")->assertNotFound();

        // a member without the Queue: their own run, never another's
        Sanctum::actingAs($member);
        $this->getJson("/api/reports/runs/{$theirs->uuid}", $this->asMember($member, $org))->assertOk();
        $this->getJson("/api/reports/runs/{$mine->uuid}", $this->asMember($member, $org))->assertNotFound();
        $this->getJson("/api/reports/runs/{$mine->uuid}/download", $this->asMember($member, $org))->assertNotFound();
    }

    public function test_queue_opens_a_report_runs_page(): void
    {
        $run = $this->runFor(UsersModel::DEVELOPER);
        $data = (new GenerateReportJob($run->id))->getDispatchData();
        $this->assertSame("reports/runs/{$run->uuid}", $data['page']);

        $row = QueueRunPresenter::row((new QueueRunRowModel)->forceFill(['uuid' => 'q-1', 'status' => 'COMPLETED', 'attempts' => 1, 'dispatch_data' => $data]));
        $this->assertSame("reports/runs/{$run->uuid}", $row['page']);
        $other = QueueRunPresenter::row((new QueueRunRowModel)->forceFill(['uuid' => 'q-2', 'status' => 'COMPLETED', 'attempts' => 1, 'dispatch_data' => ['userId' => 3]]));
        $this->assertNull($other['page']); // a job with no page of its own opens its details, as before
    }
}
