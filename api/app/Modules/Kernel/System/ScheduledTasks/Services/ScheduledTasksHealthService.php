<?php

namespace App\Modules\Kernel\System\ScheduledTasks\Services;

use App\Modules\Kernel\System\ScheduledTasks\ScheduledTaskRunsModel;
use App\Platform\Support\Helpers;
use Illuminate\Console\Scheduling\Schedule;

/**
 * GET /scheduled-tasks/health (ScheduledTasks.list): is the scheduler running? It is when some task started within the
 * last STALE_AFTER_SECONDS: tasks that run every minute exist, so a healthy cron leaves a run at least that often. The
 * server's cron entry (`php artisan schedule:run` every minute) is what feeds it, and it is the usual thing to be missing.
 * With it, the other thing a server is often set up without: enough room for PHP's compiled code (PhpCacheHealth).
 */
class ScheduledTasksHealthService
{
    public const STALE_AFTER_SECONDS = 120;

    public function execute(): array
    {
        $schedule = new Schedule(config('app.timezone'));
        AppScheduleDefinition::define($schedule);

        $everyMinute = collect($schedule->events())->filter(fn ($event) => $event->getExpression() === '* * * * *')
            ->map(fn ($event) => ['task_key' => 'command:'.$event->getSummaryForDisplay(), 'label' => $event->getSummaryForDisplay()])->values()->all();

        $lastRunAt = ScheduledTaskRunsModel::query()->whereNotNull('started_at')->orderByDesc('started_at')->value('started_at');

        $now = now();
        $seconds = $lastRunAt ? (int) $lastRunAt->diffInSeconds($now, true) : null;
        $lastRuns = app(ScheduledTasksUpcomingService::class)->lastRuns(array_column($everyMinute, 'task_key'));

        return Helpers::success([
            'last_run_at' => $lastRunAt?->toIso8601String(),
            'minutes_since' => $seconds === null ? null : intdiv($seconds, 60),
            'stale' => $everyMinute !== [] && ($seconds === null || $seconds > self::STALE_AFTER_SECONDS),
            'threshold_seconds' => self::STALE_AFTER_SECONDS,
            'checked_at' => $now->toIso8601String(),
            'php_cache' => app(PhpCacheHealth::class)->read(),
            'every_minute_tasks' => array_map(fn (array $task) => $task + ['last_run_at' => $lastRuns[$task['task_key']]['started_at'] ?? null], $everyMinute),
        ], 'Scheduler health fetched successfully');
    }
}
