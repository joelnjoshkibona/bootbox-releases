<?php

namespace App\Modules\Kernel\System\ScheduledTasks\Services;

use Illuminate\Support\Carbon;

/**
 * A cron expression in words, for the patterns the schedule and recurring announcements use ("Every minute", "Hourly",
 * "Daily at 02:00", "Weekly on Monday at 08:30", "Monthly on day 1 at 00:00"). Anything else is shown as its expression.
 * Laravel has no such helper, and a full cron-to-English parser is not needed for what is scheduled here.
 */
class CronDescription
{
    public static function describe(?string $expression, bool $recurring = true): string
    {
        $expression = trim((string) $expression);
        if ($expression === '') {
            return $recurring ? '' : __('messages.cron_once');
        }

        $parts = preg_split('/\s+/', $expression);
        if (count($parts) !== 5) {
            return $expression;
        }
        [$minute, $hour, $dayOfMonth, $month, $dayOfWeek] = $parts;

        if ($month !== '*') {
            return $expression;
        }

        if ([$minute, $hour, $dayOfMonth, $dayOfWeek] === ['*', '*', '*', '*']) {
            return __('messages.cron_every_minute');
        }

        if (preg_match('#^\*/(\d+)$#', $minute, $every) && [$hour, $dayOfMonth, $dayOfWeek] === ['*', '*', '*']) {
            return __('messages.cron_every_n_minutes', ['n' => (int) $every[1]]);
        }

        if (! self::isNumber($minute)) {
            return $expression;
        }

        if ($hour === '*' && $dayOfMonth === '*' && $dayOfWeek === '*') {
            return (int) $minute === 0 ? __('messages.cron_hourly') : __('messages.cron_hourly_at', ['minute' => str_pad($minute, 2, '0', STR_PAD_LEFT)]);
        }

        if (! self::isNumber($hour)) {
            return $expression;
        }
        $time = sprintf('%02d:%02d', (int) $hour, (int) $minute);

        if ($dayOfMonth === '*' && $dayOfWeek === '*') {
            return __('messages.cron_daily_at', ['time' => $time]);
        }

        if ($dayOfMonth === '*' && self::isNumber($dayOfWeek) && (int) $dayOfWeek <= 7) {
            // 0 and 7 are Sunday; Carbon's Monday is 1.
            $day = Carbon::now()->startOfWeek()->addDays(((int) $dayOfWeek + 6) % 7)->locale(app()->getLocale())->dayName;

            return __('messages.cron_weekly_on', ['day' => $day, 'time' => $time]);
        }

        if ($dayOfWeek === '*' && self::isNumber($dayOfMonth)) {
            return __('messages.cron_monthly_on', ['day' => (int) $dayOfMonth, 'time' => $time]);
        }

        return $expression;
    }

    private static function isNumber(string $part): bool
    {
        return preg_match('/^\d+$/', $part) === 1;
    }
}
