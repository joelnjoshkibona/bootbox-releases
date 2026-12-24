<?php

namespace App\Modules\Kernel\Messages\Notifications\Tests;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\Notifications\Channels\ChannelSender;
use App\Modules\Kernel\Messages\Notifications\Channels\DeliveryResult;
use App\Modules\Kernel\Messages\Notifications\Channels\NotificationChannels;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\System\Queue\Jobs\SendNotificationJob;
use App\Modules\Kernel\Users\Users\UsersModel;

/**
 * A product adds a delivery channel (a WhatsApp gateway) without touching the platform: it tags a ChannelSender, its key
 * becomes a channel mappings and subscriptions accept, and notifications on it are sent through it. A channel nobody
 * sends fails, never quietly turning into an in-app one.
 */
class ProductChannelTest extends NotificationsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ChatChannelDouble::$sent = [];
        ChatChannelDouble::$fail = null;
        $this->app->singleton(ChatChannelDouble::class);
        $this->app->tag([ChatChannelDouble::class], NotificationChannels::TAG);
    }

    private function notification(string $channel): NotificationsModel
    {
        return $this->createNotificationFixture([
            'recipient_user_id' => UsersModel::DEVELOPER,
            'notification_action_id' => null,
            'source_type' => 'alert',
            'channel' => $channel,
            'subject' => 'Stock is low',
            'body_text' => 'Rice is below 10 bags.',
            'status_id' => StatusesModel::PENDING,
            'dispatch_status' => 'queued',
        ]);
    }

    public function test_a_products_channel_is_a_channel_and_sends_its_notifications(): void
    {
        $this->assertContains('chat', NotificationChannels::keys());

        $n = $this->notification('chat');
        (new SendNotificationJob($n->id))->execute();

        $this->assertSame([[$n->id, 'Rice is below 10 bags.']], ChatChannelDouble::$sent);
        $this->assertSame('sent', $n->fresh()->dispatch_status);
    }

    public function test_a_send_the_channel_refuses_is_failed_with_its_reason(): void
    {
        ChatChannelDouble::$fail = 'The number is not on the chat app.';
        $n = $this->notification('chat');
        (new SendNotificationJob($n->id))->execute();

        $this->assertSame('failed', $n->fresh()->dispatch_status);
        $this->assertSame('The number is not on the chat app.', $n->fresh()->error_message);
    }

    public function test_a_channel_nobody_sends_fails(): void
    {
        $n = $this->notification('pigeon');
        (new SendNotificationJob($n->id))->execute();

        $this->assertSame('failed', $n->fresh()->dispatch_status);
    }

    public function test_mappings_and_subscriptions_accept_it(): void
    {
        $action = NotificationActionsModel::where('action_key', 'auth.otp_sent')->firstOrFail();
        $this->postJson('/api/notification-mappings/create', ['notification_action_id' => $action->id, 'mailable_class' => ChatChannelDouble::class, 'channel' => 'chat'])->assertSuccessful();
        $this->postJson('/api/notification-mappings/create', ['notification_action_id' => $action->id, 'mailable_class' => ChatChannelDouble::class, 'channel' => 'pigeon'])->assertStatus(422);
    }
}

class ChatChannelDouble implements ChannelSender
{
    /** @var list<array{0: int, 1: string}> */
    public static array $sent = [];

    public static ?string $fail = null;

    public function key(): string
    {
        return 'chat';
    }

    public function send(NotificationsModel $notification, array $payload): DeliveryResult
    {
        if (self::$fail !== null) {
            return DeliveryResult::failed(self::$fail);
        }
        self::$sent[] = [$notification->id, (string) $payload['body_text']];

        return DeliveryResult::sent('chat-1');
    }
}
