<?php

namespace App\Platform\Support\Notify;

use App\Modules\Kernel\Messages\Notifications\NotificationDeliveriesModel;
use App\Modules\Kernel\Messages\Notifications\UserNotificationPreferencesModel;
use App\Modules\Kernel\System\Settings\SettingsModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The channel rules shared by approval notices and a product's own alerts: for one user and one channel,
 * in this order, skipped opted_out (their own switch, unless a step marks it required) → no_phone (SMS) → no_app
 * (push) → no_email (email) → held (SMS and push inside the organization's quiet hours, unless required; release_at =
 * the window's end) → sent. In-app always goes. An SMS to someone outside the organization only meets the quiet hours.
 */
class ChannelDispatcher
{
    public const CHANNELS = ['in_app', 'push', 'sms', 'email'];

    public const OPT_OUT_CHANNELS = ['email', 'sms', 'push'];

    /** the organization's quiet hours {on, from, to} (default 20:00–07:00, on). Call inside the organization. */
    public static function quietHours(): array
    {
        $value = SettingsModel::getSetting('quiet_hours');
        $value = is_array($value) ? $value : (is_string($value) ? (json_decode($value, true) ?: []) : []);

        return [
            'on' => (bool) ($value['on'] ?? true),
            'from' => (string) ($value['from'] ?? '20:00'),
            'to' => (string) ($value['to'] ?? '07:00'),
        ];
    }

    /** Whether $at (the organization's time) falls inside the quiet window. */
    public static function inQuiet(CarbonImmutable $at, array $quiet): bool
    {
        if (! $quiet['on']) {
            return false;
        }
        $now = $at->setTimezone(config('app.timezone'))->format('H:i');
        $from = substr($quiet['from'], 0, 5);
        $to = substr($quiet['to'], 0, 5);
        if ($from === $to) {
            return false;
        }

        return $from > $to ? ($now >= $from || $now < $to) : ($now >= $from && $now < $to);
    }

    /** When the quiet window that contains $at ends. */
    public static function quietEnds(CarbonImmutable $at, array $quiet): CarbonImmutable
    {
        $at = $at->setTimezone(config('app.timezone'));
        [$h, $m] = array_map('intval', explode(':', substr($quiet['to'], 0, 5)) + [0, 0]);
        $end = $at->setTime($h, $m);

        return $end->lessThanOrEqualTo($at) ? $end->addDay() : $end;
    }

    /** @return string[] "userId:channel" pairs the users turned off (core preferences, category approvals) */
    public static function optedOut(array $userIds, int $organizationId): array
    {
        if ($userIds === []) {
            return [];
        }

        return UserNotificationPreferencesModel::withoutGlobalScopes()
            ->where('organization_id', $organizationId)->whereIn('user_id', $userIds)
            ->where('category', UserNotificationPreferencesModel::CATEGORY_APPROVALS)->where('enabled', false)->whereNull('deleted_at')
            ->get(['user_id', 'channel'])->map(fn ($r) => $r->user_id.':'.$r->channel)->all();
    }

    /** @return int[] who has the app (an active device token) */
    public static function pushUsers(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return DB::table('user_device_tokens')->whereIn('user_id', $userIds)->where('is_active', true)->whereNull('deleted_at')
            ->pluck('user_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * [status, skip_reason] for one user and channel.
     *
     * @param  object|null  $member  {phone, email}
     */
    public static function status(string $channel, int $userId, ?object $member, bool $hasPush, array $optedOut, bool $required, array $quiet, CarbonImmutable $now): array
    {
        return match (true) {
            $channel === 'in_app' => [NotificationDeliveriesModel::STATUS_SENT, null],
            ! $required && in_array($userId.':'.$channel, $optedOut, true) => [NotificationDeliveriesModel::STATUS_SKIPPED, 'opted_out'],
            $channel === 'sms' && ! ($member->phone ?? null) => [NotificationDeliveriesModel::STATUS_SKIPPED, 'no_phone'],
            $channel === 'push' && ! $hasPush => [NotificationDeliveriesModel::STATUS_SKIPPED, 'no_app'],
            $channel === 'email' && ! ($member->email ?? null) => [NotificationDeliveriesModel::STATUS_SKIPPED, 'no_email'],
            in_array($channel, ['sms', 'push'], true) && ! $required && self::inQuiet($now, $quiet) => [NotificationDeliveriesModel::STATUS_HELD, null],
            default => [NotificationDeliveriesModel::STATUS_SENT, null],
        };
    }
}
