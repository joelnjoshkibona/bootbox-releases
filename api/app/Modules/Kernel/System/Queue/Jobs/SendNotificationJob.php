<?php

namespace App\Modules\Kernel\System\Queue\Jobs;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;
use App\Modules\Kernel\Messages\Notifications\Channels\NotificationChannels;
use App\Modules\Kernel\Messages\Notifications\Enums\NotificationChannel;
use App\Modules\Kernel\Messages\Notifications\NotificationDeliveriesModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\System\Queue\BaseQueueJob;
use App\Modules\Kernel\Users\UserDeviceTokens\UserDeviceTokensModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\AppLog;
use App\Platform\Support\Notify\FcmSender;
use App\Platform\Support\Sms\SmsGateway;
use App\Platform\Support\Sms\SmsResult;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * SendNotificationJob
 *
 * Processes a single notification dispatch record:
 *  1. Loads the notification with all required relationships
 *  2. Finds the active mapping for (action, channel) and resolves its mailable/handler class
 *  3. For email: builds the Laravel Mailable (Blade views render subject + body)
 *     For sms/push/inapp: instantiates the NotificationMessage handler and calls build($data)
 *  4. Stores resolved subject/body_html/body_text back onto the notification record
 *  5. Dispatches to the appropriate channel driver (inapp / email / sms / push)
 *  6. Updates status to SENT or FAILED accordingly
 */
class SendNotificationJob extends BaseQueueJob
{
    protected string $queueJobTypeKey = 'notification.send';

    // tries and backoff are intentionally NOT hardcoded here.
    // They are injected into the job payload at dispatch time by
    // PriorityDatabaseQueue::buildDatabaseRecord() from QueueJobTypesModel,
    // so the DB registry (QueueSeederData.json) is the single source of truth.

    public function __construct(
        private readonly int $notificationId
    ) {}

    public function execute(): void
    {
        $notification = NotificationsModel::with([
            'action',
            'recipient',
            'status',
        ])->find($this->notificationId);

        if (! $notification) {
            AppLog::error('Notifications', 'send.missing', 'Notification not found', ['notification_id' => $this->notificationId]);

            return;
        }

        $notification->update(['dispatch_status' => 'sending']);

        $data = $notification->data ?? [];
        $mailable = null;

        if (in_array($notification->source_type, ['announcement', 'request', 'alert'], true)) {
            // Content was pre-rendered (AnnouncementDispatchJob, ApprovalNotifier for an approval request, a product's own alert service) — skip mapping/mailable lookup.
            $payload = [
                'subject' => $notification->subject,
                'body_html' => $notification->body_html,
                'body_text' => $notification->body_text,
                'action_url' => $data['action_url'] ?? null,
                'action_label' => $data['action_label'] ?? null,
            ];
        } else {
            // Normal action-driven path: find the active mapping and resolve its mailable/handler class.
            $mapping = NotificationMappingsModel::where('notification_action_id', $notification->notification_action_id)
                ->where('channel', $notification->channel)
                ->where('is_active', true)
                ->first();

            if (! $mapping || ! $mapping->mailable_class) {
                $reason = "No active mapping/mailable found for action #{$notification->notification_action_id} "
                    ."and channel '{$notification->channel}'.";
                AppLog::error('Notifications', 'send.unmapped', 'No active mapping for the action and channel', ['notification_id' => (int) $notification->id, 'action_id' => (int) $notification->notification_action_id, 'channel' => (string) $notification->channel]);
                self::markFailed($notification, $reason);

                return;
            }

            $mailableClass = $mapping->mailable_class;

            if ($notification->channel === 'email') {
                // Email: the Mailable's build() resolves the subject and renders the Blade views.
                $mailable = new $mailableClass($data);
                $bodyHtml = $mailable->render(); // triggers build(), also resolves $mailable->subject
                $subject = $mailable->subject;

                $payload = [
                    'subject' => $subject,
                    'body_html' => $bodyHtml,
                    'body_text' => null,
                    'action_url' => $data['action_url'] ?? null,
                    'action_label' => $data['action_label'] ?? null,
                ];

                // Persist resolved content to explicit columns before dispatch attempt.
                // subject is varchar(255) -- truncate what's STORED only; the
                // Mailable itself (already built above) keeps its full subject
                // for the actual send, this is purely for the mirror column.
                $notification->update([
                    'subject' => mb_substr($subject, 0, 255),
                    'body_html' => $bodyHtml,
                ]);
            } else {
                // SMS / push / inapp: the mapped class implements NotificationMessage::build().
                $handler = new $mailableClass;
                $result = UsersModel::inTheirLanguage((int) $notification->recipient_user_id, fn () => $handler->build($data)); // in the language of the user it goes to

                $payload = [
                    'subject' => $result['subject'] ?? null,
                    'body_html' => $result['body'] ?? '',
                    'body_text' => $result['body'] ?? '',
                    'action_url' => $data['action_url'] ?? null,
                    'action_label' => $data['action_label'] ?? null,
                ];

                // Persist resolved content to explicit columns before dispatch attempt.
                // subject is varchar(255) -- truncate what's STORED only; $payload
                // (used for the actual channel dispatch below) keeps the full text.
                $notification->update([
                    'subject' => $payload['subject'] !== null ? mb_substr($payload['subject'], 0, 255) : null,
                    'body_html' => $payload['body_html'],
                    'body_text' => $payload['body_text'],
                ]);
            }
        }

        // Dispatch to the correct channel driver
        $channelSlug = $notification->channel ?? '';
        $sender = NotificationChannels::sender($channelSlug);

        if ($sender !== null) {
            // a channel a product added (ChannelSender): it sends, and says whether it did
            $result = $sender->send($notification, $payload);
            if (! $result->ok) {
                self::markFailed($notification, $result->error);
                self::markDelivery($notification, ['status' => NotificationDeliveriesModel::STATUS_FAILED, 'error' => $result->error, 'sent_at' => null]);

                return;
            }
            self::markDelivery($notification, ['provider_ref' => $result->ref]);
        } elseif (! in_array($channelSlug, ['', 'in_app', ...NotificationChannel::values()], true)) {
            // a channel nobody sends (a product's channel taken away): failed, never quietly shown in-app instead
            $reason = "No channel sends \"{$channelSlug}\".";
            self::markFailed($notification, $reason);
            self::markDelivery($notification, ['status' => NotificationDeliveriesModel::STATUS_FAILED, 'error' => $reason, 'sent_at' => null]);

            return;
        } elseif ($channelSlug === 'sms') {
            $result = self::dispatchSms($notification, $payload);
            if (! $result->ok) {
                self::markFailed($notification, $result->error);
                self::markDelivery($notification, ['status' => NotificationDeliveriesModel::STATUS_FAILED, 'error' => $result->error, 'sent_at' => null]);

                return;
            }
            self::markDelivery($notification, ['provider_ref' => $result->ref]);
        } else {
            match ($channelSlug) {
                'email' => self::dispatchEmail($notification, $payload, $mailable),
                'push' => self::dispatchPush($notification, $payload),
                default => self::dispatchInApp($notification, $payload),
            };
        }

        // Mark as SENT
        self::markSent($notification);
    }

    public function getDispatchData(): array
    {
        // Key field for dashboard: notification_id.
        return ['notification_id' => $this->notificationId];
    }

    // getRunPayload() inherits from BaseQueueJob and returns getDispatchData() automatically.

    // ── Channel drivers ──

    protected static function dispatchInApp(NotificationsModel $notification, array $payload): void
    {
        // Payload is stored in notifications.payload — frontend reads directly.
    }

    protected static function dispatchEmail(NotificationsModel $notification, array $payload, ?Mailable $mailable = null): void
    {
        $recipientEmail = $notification->recipient?->email ?? $notification->recipient_email ?? null;

        if (empty($recipientEmail)) {
            $reason = "Notification #{$notification->id} has no recipient email address.";
            AppLog::error('Notifications', 'send.no_address', 'The notification has no recipient email address', ['notification_id' => (int) $notification->id]);
            self::markFailed($notification, $reason);

            return;
        }

        if ($mailable !== null) {
            // Action-driven path: a concrete Mailable was resolved from notification_mappings.
            Mail::to($recipientEmail)->send($mailable);

            return;
        }

        // Announcement path: content was pre-rendered onto the notification record — no Mailable class involved.
        $subject = $payload['subject'] ?? 'Notification';
        $bodyHtml = $payload['body_html'] ?? '';
        $bodyText = $payload['body_text'] ?? strip_tags($bodyHtml);

        Mail::html($bodyHtml, function ($message) use ($recipientEmail, $subject, $bodyText) {
            $message->to($recipientEmail)
                ->subject($subject)
                ->text($bodyText);
        });
    }

    /** through the SmsGateway (log | fake | njiwa) to the recipient's phone; the title and the text as one message. */
    protected static function dispatchSms(NotificationsModel $notification, array $payload): SmsResult
    {
        $phone = $notification->recipient?->phone;
        if (! $phone) {
            return SmsResult::failed('No phone number.');
        }
        $body = trim((string) ($payload['body_text'] ?? strip_tags((string) ($payload['body_html'] ?? ''))));
        $subject = trim((string) ($payload['subject'] ?? ''));

        return app(SmsGateway::class)->send($phone, $subject !== '' && $body !== '' ? $subject.': '.$body : ($subject.$body), 'notification-'.$notification->id);
    }

    /**
     * The delivery this notification carries (an alert's data.delivery_id, an approval notice's provider_ref), updated
     * with what the send did.
     */
    protected static function markDelivery(NotificationsModel $notification, array $values): void
    {
        $id = ($notification->data ?? [])['delivery_id'] ?? null;
        $query = NotificationDeliveriesModel::withoutGlobalScopes();
        $id ? $query->whereKey($id) : $query->where('provider_ref', (string) $notification->id)->where('channel', (string) $notification->channel);
        $query->update($values);
    }

    protected static function dispatchPush(NotificationsModel $notification, array $payload): void
    {
        $user = $notification->recipient;

        $messageData = [
            'title' => $payload['subject'] ?? '',
            'body' => $payload['body_text'] ?? strip_tags($payload['body_html'] ?? ''),
            'action_url' => $payload['action_url'] ?? '',
            'action_label' => $payload['action_label'] ?? '',
            'notification_id' => (string) $notification->id,
        ];

        // ── Web Push (browsers) ──
        $webSubs = $user->deviceTokens()
            ->where('is_active', true)
            ->whereNotNull('endpoint')
            ->get(['id', 'endpoint', 'p256dh', 'auth_key']);

        if ($webSubs->isNotEmpty()) {
            self::sendWebPush($webSubs, $messageData, $user->id);
        }

        // ── Native FCM (Android/iOS) ──
        $nativeTokens = $user->deviceTokens()
            ->where('is_active', true)
            ->whereNotNull('token')
            ->whereNull('endpoint')
            ->get(['id', 'token']);

        if ($nativeTokens->isNotEmpty()) {
            self::sendFcmPush($nativeTokens, $messageData, $user->id);
        }

        if ($webSubs->isEmpty() && $nativeTokens->isEmpty()) {
            AppLog::info('Notifications', 'push.none', 'No active push subscriptions: push skipped', ['user_id' => (int) $user->id]);
        }
    }

    // ── Web Push via VAPID ──

    protected static function sendWebPush($subscriptions, array $data, int $userId): void
    {
        $webPush = new WebPush([
            'VAPID' => [
                'subject' => 'mailto:'.config('mail.from.address', 'admin@example.com'),
                'publicKey' => config('webpush.vapid_public_key'),
                'privateKey' => config('webpush.vapid_private_key'),
            ],
        ]);

        $messageJson = json_encode($data);

        foreach ($subscriptions as $sub) {
            $webPush->queueNotification(
                Subscription::create([
                    'endpoint' => $sub->endpoint,
                    'keys' => ['p256dh' => $sub->p256dh, 'auth' => $sub->auth_key],
                ]),
                $messageJson
            );
        }

        $successCount = 0;
        foreach ($webPush->flush() as $report) {
            if ($report->isSuccess()) {
                $successCount++;
            } else {
                $endpoint = (string) $report->getRequest()->getUri();
                UserDeviceTokensModel::where('endpoint', $endpoint)->update(['is_active' => false]);
                AppLog::warning('Notifications', 'webpush.gone', 'A Web Push subscription was refused and switched off', ['user_id' => $userId]);
            }
        }

        AppLog::info('Notifications', 'webpush.done', 'Web Push sent', ['user_id' => $userId, 'sent' => $successCount, 'devices' => $subscriptions->count()]);
    }

    // ── Native FCM via HTTP v1 API ──

    protected static function sendFcmPush($tokens, array $data, int $userId): void
    {
        FcmSender::send($tokens, $data, $userId);
    }

    /**
     * Called by Laravel when the job is permanently failed (all retries exhausted).
     * Updates the notification record so the status reflects the failure.
     */
    public function failed(\Throwable $e): void
    {
        AppLog::error('Notifications', 'send.gave_up', 'A notification failed for good (retries exhausted)', ['notification_id' => $this->notificationId] + AppLog::reason($e));

        $notification = NotificationsModel::find($this->notificationId);
        if ($notification) {
            self::markFailed($notification, $e->getMessage());
        }
    }

    // ── Status helpers ──

    protected static function markSent(NotificationsModel $notification): void
    {
        $notification->update([
            'status_id' => StatusesModel::ACTIVE,
            'dispatch_status' => 'sent',
            'sent_at' => now(),
        ]);
    }

    protected static function markFailed(NotificationsModel $notification, ?string $reason = null): void
    {
        $notification->update(array_filter([
            'status_id' => StatusesModel::INACTIVE,
            'dispatch_status' => 'failed',
            'failed_at' => now(),
            'error_message' => $reason ? mb_substr($reason, 0, 2000) : null,
        ], fn ($v) => $v !== null));
    }
}
