<?php

namespace App\Modules\Kernel\Messages\Notifications\Tests;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\System\Queue\Jobs\SendNotificationJob;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Mail;

/**
 * dispatch_status previously never left 'queued' -- markSent()/markFailed()
 * only touched status_id, not the column NotificationsStatsService actually
 * groups by for the dashboard's Pending/Sent/Failed counts. A subject over
 * 255 chars (varchar(255)) also threw a PDOException mid-job, permanently
 * failing an otherwise-successful send. Both fixed together since the
 * second bug was masking whether the first one worked at all.
 */
class SendNotificationJobTest extends NotificationsTestCase
{
    protected function createOtpNotification(array $overrides = []): NotificationsModel
    {
        $action = NotificationActionsModel::where('action_key', 'auth.otp_sent')->firstOrFail();

        return $this->createNotificationFixture(array_merge([
            'recipient_user_id' => UsersModel::DEVELOPER,
            'recipient_email' => null,
            'notification_action_id' => $action->id,
            'channel' => 'email',
            'status_id' => StatusesModel::PENDING,
            'dispatch_status' => 'queued',
            'data' => ['action_type' => 'Login', 'code' => '123456'],
        ], $overrides));
    }

    public function test_a_successful_send_marks_dispatch_status_sent(): void
    {
        Mail::fake();
        $notification = $this->createOtpNotification();

        (new SendNotificationJob($notification->id))->execute();

        $notification->refresh();
        $this->assertSame('sent', $notification->dispatch_status);
        $this->assertEquals(StatusesModel::ACTIVE, $notification->status_id);
        $this->assertNotNull($notification->sent_at);
    }

    public function test_a_missing_mapping_marks_dispatch_status_failed(): void
    {
        Mail::fake();
        $notification = $this->createOtpNotification(['channel' => 'sms']); // no sms mapping seeded for auth.otp_sent

        (new SendNotificationJob($notification->id))->execute();

        $notification->refresh();
        $this->assertSame('failed', $notification->dispatch_status);
        $this->assertEquals(StatusesModel::INACTIVE, $notification->status_id);
        $this->assertNotNull($notification->failed_at);
        $this->assertNotEmpty($notification->error_message);
    }

    public function test_a_subject_over_255_chars_is_truncated_not_fatal(): void
    {
        Mail::fake();
        $notification = $this->createOtpNotification([
            'data' => ['action_type' => str_repeat('Very Long Action Type ', 20)], // pushes "{action_type} OTP Verification" past 255 chars
        ]);

        (new SendNotificationJob($notification->id))->execute();

        $notification->refresh();
        $this->assertSame('sent', $notification->dispatch_status);
        $this->assertLessThanOrEqual(255, mb_strlen($notification->subject));
    }
}
