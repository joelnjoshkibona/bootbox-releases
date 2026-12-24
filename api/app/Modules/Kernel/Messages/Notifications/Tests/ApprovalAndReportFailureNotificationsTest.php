<?php

namespace App\Modules\Kernel\Messages\Notifications\Tests;

use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationDispatchService;
use App\Modules\Kernel\Users\Users\UsersModel;
use Tests\TestCase;

/**
 * approval.step_assigned (sent to each approver when a request reaches their step) and
 * report.failed (sent to whoever requested a report that failed) were seeded as notification
 * actions and dispatched by the code, but no mapping was seeded for either, so dispatch() created
 * nothing: on a fresh install approvers were never told a request was waiting for them. Both now
 * have an in-app (bell) mapping.
 */
class ApprovalAndReportFailureNotificationsTest extends TestCase
{
    public function test_an_approver_gets_an_in_app_notification(): void
    {
        $ids = app(NotificationDispatchService::class)->dispatch(UsersModel::DEVELOPER, 'approval.step_assigned', [
            'number' => 'RQ-2026-0042',
            'request_id' => 42,
            'step_no' => 2,
        ]);

        $this->assertCount(1, $ids);
        $notification = NotificationsModel::findOrFail($ids[0])->fresh();
        $this->assertSame('inapp', $notification->channel);
        $this->assertSame('Approval needed: RQ-2026-0042', $notification->subject);
        $this->assertStringContainsString('step 2', $notification->body_text);
    }

    public function test_a_failed_report_notifies_its_requester_in_app(): void
    {
        $ids = app(NotificationDispatchService::class)->dispatch(UsersModel::DEVELOPER, 'report.failed', [
            'report_type' => 'user_activity',
            'report_uuid' => 'abc',
            'error_message' => 'Disk full',
        ]);

        $this->assertCount(1, $ids);
        $notification = NotificationsModel::findOrFail($ids[0])->fresh();
        $this->assertSame('inapp', $notification->channel);
        $this->assertSame('Your user_activity report failed', $notification->subject);
        $this->assertStringContainsString('Disk full', $notification->body_text);
    }
}
