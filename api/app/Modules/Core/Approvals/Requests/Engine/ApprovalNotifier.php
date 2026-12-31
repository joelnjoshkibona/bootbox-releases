<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\Notifications\NotificationDeliveriesModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\System\Queue\Jobs\SendNotificationJob;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\Notify\ChannelDispatcher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Approval notifications, mirroring dispatch() in parts_appr.js. The workflow sets the channels and which
 * events go out; a step may override the channels and mark them required. For each user and channel one
 * notification_deliveries row says what happened:
 *   skipped: turned off by them (opted out, unless the step is required), no phone number, no phone app, no email;
 *   held: SMS and push inside the organization's quiet hours (unless the step is required), released when they end;
 *   sent: handed to the notification pipeline (in-app bell, email, SMS, push).
 */
class ApprovalNotifier
{
    public const EVENT_WAITING = 'waiting';

    public const EVENT_REMIND = 'remind';

    public const EVENT_ESCALATE = 'escalate';

    public const EVENT_DECISION = 'decision';

    public const EVENTS = [self::EVENT_WAITING, self::EVENT_REMIND, self::EVENT_ESCALATE, self::EVENT_DECISION];

    public const CHANNELS = ['in_app', 'email', 'sms', 'push'];

    public const OPT_OUT_CHANNELS = ['email', 'sms', 'push'];

    /** The workflow defaults a new type gets (defaultNotify in parts_appr.js). */
    public static function defaults(): array
    {
        return [
            'channels' => ['in_app', 'email'],
            'events' => [self::EVENT_WAITING => true, self::EVENT_REMIND => true, self::EVENT_ESCALATE => true, self::EVENT_DECISION => true],
            'remind_hours' => 24,
            'remind_max' => 3,
        ];
    }

    /** A type's notify settings, filled out with the defaults; in-app is always on. */
    public static function settingsOf(?RequestTypesModel $type): array
    {
        $stored = (array) ($type?->notify_settings ?? []);
        $defaults = self::defaults();
        $channels = array_values(array_intersect(self::CHANNELS, (array) ($stored['channels'] ?? $defaults['channels'])));
        $events = [];
        foreach (self::EVENTS as $event) {
            $events[$event] = (bool) ($stored['events'][$event] ?? $defaults['events'][$event]);
        }

        return [
            'channels' => in_array('in_app', $channels, true) ? $channels : array_merge(['in_app'], $channels),
            'events' => $events,
            'remind_hours' => max(1, (int) ($stored['remind_hours'] ?? $defaults['remind_hours'])),
            'remind_max' => max(0, (int) ($stored['remind_max'] ?? $defaults['remind_max'])),
        ];
    }

    /** The channels a step sends on: its own when it overrides them, else the workflow's. In-app always. */
    public static function channelsFor(RequestTypesModel $type, ?RequestTypeStepsModel $step): array
    {
        $channels = $step && $step->notify_channels !== null
            ? array_values(array_intersect(self::CHANNELS, (array) $step->notify_channels))
            : self::settingsOf($type)['channels'];

        return in_array('in_app', $channels, true) ? $channels : array_merge(['in_app'], $channels);
    }

    /** the organization's quiet hours {on, from, to} (default 20:00–07:00, on). Call inside the organization. */
    public static function quietHours(): array
    {
        return ChannelDispatcher::quietHours();
    }

    /** Whether $at (app time, EAT) falls inside the quiet window. */
    public static function inQuiet(CarbonImmutable $at, array $quiet): bool
    {
        return ChannelDispatcher::inQuiet($at, $quiet);
    }

    /** When the quiet window that contains $at ends. */
    public static function quietEnds(CarbonImmutable $at, array $quiet): CarbonImmutable
    {
        return ChannelDispatcher::quietEnds($at, $quiet);
    }

    /**
     * Sends one event about a request to users and writes a notification_deliveries row per user and channel.
     * $step is the step the event is about (null for the decision). Nothing goes out when the workflow has the event off.
     *
     * @param  int[]  $userIds
     */
    public static function dispatch(RequestsModel $request, string $event, array $userIds, ?RequestTypeStepsModel $step, ApprovalRoster $roster): void
    {
        $type = RequestTypesModel::withoutGlobalScopes()->find($request->request_type_id);
        $userIds = array_values(array_unique(array_filter(array_map('intval', $userIds))));
        if (! $type || ! $userIds || ! self::settingsOf($type)['events'][$event]) {
            return;
        }
        CurrentOrganization::instance()->run((int) $request->organization_id, function () use ($request, $event, $userIds, $step, $roster, $type) {
            $channels = self::channelsFor($type, $step);
            $required = (bool) ($step?->notify_required);
            $now = CarbonImmutable::now();
            $quiet = self::quietHours();
            $batch = (string) Str::ulid();
            $optedOut = ChannelDispatcher::optedOut($userIds, (int) $request->organization_id);

            foreach ($userIds as $userId) {
                $user = $roster->find($userId) ?? self::looseUser($userId);
                foreach ($channels as $channel) {
                    [$status, $reason] = ChannelDispatcher::status($channel, $userId, $user, $roster->hasPush($userId), $optedOut, $required, $quiet, $now);

                    $delivery = NotificationDeliveriesModel::query()->create([
                        'organization_id' => $request->organization_id,
                        'user_id' => $userId,
                        'notifiable_type' => RequestsModel::class,
                        'notifiable_id' => $request->id,
                        'step_no' => $step?->step_no,
                        'event' => $event,
                        'channel' => $channel,
                        'status' => $status,
                        'skip_reason' => $reason,
                        'release_at' => $status === NotificationDeliveriesModel::STATUS_HELD ? self::quietEnds($now, $quiet) : null,
                        'sent_at' => $status === NotificationDeliveriesModel::STATUS_SENT ? $now : null,
                        'batch' => $batch,
                        'created_by_id' => Auth::id() ?? UsersModel::SYSTEM,
                    ]);

                    if ($status === NotificationDeliveriesModel::STATUS_SENT) {
                        self::send($delivery, $request, $step);
                    }
                }
            }
        });
    }

    /** Sends the held SMS and push whose quiet hours have ended (scheduled). @return int how many */
    public static function releaseHeld(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $released = 0;
        $held = NotificationDeliveriesModel::withoutGlobalScopes()->where('status', NotificationDeliveriesModel::STATUS_HELD)
            ->where('notifiable_type', RequestsModel::class)->where('release_at', '<=', $now)->whereNull('deleted_at')->orderBy('id')->get();
        foreach ($held as $delivery) {
            $request = RequestsModel::withoutGlobalScopes()->find($delivery->notifiable_id);
            if (! $request) {
                continue;
            }
            CurrentOrganization::instance()->run((int) $delivery->organization_id, function () use ($delivery, $request, $now) {
                $step = $delivery->step_no ? RequestTypeStepsModel::query()->where('request_type_id', $request->request_type_id)->where('step_no', $delivery->step_no)->first() : null;
                $delivery->update(['status' => NotificationDeliveriesModel::STATUS_SENT, 'sent_at' => $now]);
                self::send($delivery, $request, $step);
            });
            $released++;
        }

        return $released;
    }

    /**
     * The reminders due now for one open request: every remind_hours since its step opened, up to remind_max.
     * Returns whether one was sent.
     */
    public static function remindIfDue(RequestsModel $request, ?CarbonImmutable $now = null): bool
    {
        $now ??= CarbonImmutable::now();
        $next = self::nextReminder($request, $now);
        if ($next === null || $next['done'] || $next['in_hours'] > 0) {
            return false;
        }

        return CurrentOrganization::instance()->run((int) $request->organization_id, function () use ($request) {
            ApprovalEngine::sendReminder($request, ApprovalEngine::roster($request));

            return true;
        });
    }

    /**
     * null (closed, or reminders off) | {done: true, max} | {done: false, in_hours, n, max}: when the next scheduled
     * reminder of the current step goes, and which one it is. Reminders sent now by a user count too.
     */
    public static function nextReminder(RequestsModel $request, ?CarbonImmutable $now = null): ?array
    {
        $now ??= CarbonImmutable::now();
        $type = RequestTypesModel::withoutGlobalScopes()->find($request->request_type_id);
        $settings = self::settingsOf($type);
        if (! ApprovalEngine::isOpen($request) || ! $settings['events'][self::EVENT_REMIND] || $settings['remind_max'] < 1) {
            return null;
        }

        $sent = self::remindersOfStep($request);
        $max = $settings['remind_max'];
        if ($sent['count'] >= $max) {
            return ['done' => true, 'max' => $max];
        }

        $due = CarbonImmutable::parse($sent['last'] ?? self::stepOpenedAt($request))->addHours($settings['remind_hours']);
        $inHours = max(0, (int) ceil($now->diffInMinutes($due, false) / 60));

        return ['done' => false, 'in_hours' => $inHours, 'n' => $sent['count'] + 1, 'max' => $max];
    }

    /** @return array{count: int, last: ?string} reminder batches sent for the current step */
    private static function remindersOfStep(RequestsModel $request): array
    {
        $rows = NotificationDeliveriesModel::withoutGlobalScopes()
            ->where('notifiable_type', RequestsModel::class)->where('notifiable_id', $request->id)
            ->where('event', self::EVENT_REMIND)->where('step_no', $request->current_step)
            ->groupBy('batch')->selectRaw('batch, min(created_at) as at')->orderBy('at')->get();

        return ['count' => $rows->count(), 'last' => $rows->last()?->at];
    }

    /** When the current step opened: the last decision that moved the request on, else when it was raised. */
    public static function stepOpenedAt(RequestsModel $request): string
    {
        $first = NotificationDeliveriesModel::withoutGlobalScopes()
            ->where('notifiable_type', RequestsModel::class)->where('notifiable_id', $request->id)
            ->where('event', self::EVENT_WAITING)->where('step_no', $request->current_step)->min('created_at');

        return (string) ($first ?? DB::table('request_approvals')->where('request_id', $request->id)->where('step_no', '<', $request->current_step)->max('acted_at') ?? $request->created_at);
    }

    private static function looseUser(int $userId): ?object
    {
        $user = DB::table('users')->where('id', $userId)->first(['id', 'email', 'phone']);

        return $user ? (object) ['email' => $user->email ?: null, 'phone' => $user->phone ?: null] : null;
    }

    /** Hands one delivery to the notification pipeline (in-app bell, email, SMS, push), pre-rendered. */
    private static function send(NotificationDeliveriesModel $delivery, RequestsModel $request, ?RequestTypeStepsModel $step): void
    {
        try {
            // in the language of the user it goes to
            [$subject, $body] = UsersModel::inTheirLanguage((int) $delivery->user_id, fn () => self::message($delivery->event, $request, $step));
            $slug = Organizations::find((int) $request->organization_id)?->slug;
            $notification = NotificationsModel::query()->create([
                'recipient_user_id' => $delivery->user_id,
                'channel' => $delivery->channel === 'in_app' ? 'inapp' : $delivery->channel,
                'location_id' => $request->location_id ?? $request->organization_id,
                'source_type' => 'request',
                'source_id' => $request->id,
                'subject' => mb_substr($subject, 0, 255),
                'body_html' => e($body),
                'body_text' => $body,
                'data' => [
                    'request_uuid' => $request->uuid,
                    'number' => $request->number,
                    'event' => $delivery->event,
                    'action_url' => $slug ? "/{$slug}/approvals/{$request->uuid}" : null,
                    'action_label' => __('Open the request'),
                    'needs_permission' => 'Requests.view',
                ],
                'status_id' => StatusesModel::PENDING,
                'dispatch_status' => 'queued',
                'queued_at' => now(),
                'attempt_count' => 0,
                'created_by_id' => Auth::id() ?? UsersModel::SYSTEM,
            ]);
            $delivery->update(['provider_ref' => (string) $notification->id]);
            SendNotificationJob::dispatch($notification->id);
        } catch (\Throwable $e) {
            Log::warning("Approvals: delivery #{$delivery->id} could not be sent: ".$e->getMessage());
            $delivery->update(['status' => NotificationDeliveriesModel::STATUS_FAILED, 'error' => mb_substr($e->getMessage(), 0, 2000)]);
        }
    }

    /** @return array{0: string, 1: string} subject and body. Email carries a link to the request only, never one-click approve. */
    private static function message(string $event, RequestsModel $request, ?RequestTypeStepsModel $step): array
    {
        $label = ((array) $request->subject_meta)['label'] ?? null;
        $what = $request->number.($label ? ' · '.$label : '');
        $type = RequestTypesModel::withoutGlobalScopes()->find($request->request_type_id)?->name ?? __('Request');
        $with = ['request' => $what, 'type' => $type, 'step' => $step?->name ?: __('a step'), 'reason' => __((string) $request->not_run_reason)];
        $decided = match ($request->status) {
            RequestsModel::STATUS_APPROVED => [__('Approved: :request', $with), __('Your request :request was approved.', $with)],
            RequestsModel::STATUS_REJECTED => [__('Rejected: :request', $with), __('Your request :request was rejected.', $with)],
            RequestsModel::STATUS_CANCELED => [__('Canceled: :request', $with), __('Your request :request was canceled.', $with)],
            default => [ucfirst($request->status).": {$what}", "{$type} {$what}"],
        };

        return match ($event) {
            self::EVENT_WAITING => [__('Approval needed: :request', $with), __(':type :request is waiting for your decision. Open it to approve or reject it.', $with)],
            self::EVENT_REMIND => [__('Reminder: :request', $with), __(':type :request is still waiting for your decision.', $with)],
            self::EVENT_ESCALATE => [__('Needs you: :request', $with), __(':type :request has too few users who can approve :step, so it came to you.', $with)],
            self::EVENT_DECISION => $request->not_run_reason === null
                ? $decided
                : [__('Approved, but not run: :request', $with), __('Your request :request was approved, but it was not run: :reason', $with)],
            default => $decided,
        };
    }

    /** Text for the Notifications tab. */
    public static function why(NotificationDeliveriesModel $delivery, array $quiet): string
    {
        if ($delivery->status === NotificationDeliveriesModel::STATUS_SKIPPED) {
            return match ($delivery->skip_reason) {
                'opted_out' => __('turned off by them'),
                'no_phone' => __('no phone number'),
                'no_app' => __('no phone app'),
                'no_email' => __('no email'),
                default => (string) $delivery->skip_reason,
            };
        }
        if ($delivery->status === NotificationDeliveriesModel::STATUS_HELD) {
            return __('quiet hours, sends at :time', ['time' => $delivery->release_at?->format('H:i') ?? substr($quiet['to'], 0, 5)]);
        }
        if ($delivery->status === NotificationDeliveriesModel::STATUS_SENT && $delivery->release_at) {
            return __('held for quiet hours, sent at :time', ['time' => $delivery->release_at->format('H:i')]);
        }
        if ($delivery->status === NotificationDeliveriesModel::STATUS_FAILED) {
            return __('could not be sent');
        }

        return '';
    }
}
