<?php

namespace App\Modules\Core\Messages\Announcements\Services;

use App\Modules\Core\Messages\Announcements\AnnouncementsModel;
use App\Modules\Kernel\System\ScheduledTasks\ScheduledTaskRunsModel;
use App\Platform\Support\AppLog;
use Cron\CronExpression;

/**
 * Closes the gap AnnouncementsScheduleService left open: nothing else in this
 * codebase ever reads a announcement's scheduled_at/next_run_at to actually
 * send it. Runs every minute via bootstrap/app.php's withSchedule(), wrapped
 * with TrackScheduledEventService like every other scheduled task.
 */
class ProcessDueAnnouncementsService
{
    public function execute(): void
    {
        $due = AnnouncementsModel::where('status', 'scheduled')
            ->whereNotNull('next_run_at')
            ->where('next_run_at', '<=', now())
            ->get();

        foreach ($due as $announcement) {
            $this->dispatchOne($announcement);
        }
    }

    protected function dispatchOne(AnnouncementsModel $announcement): void
    {
        $startedAtMs = (int) (microtime(true) * 1000);

        $run = ScheduledTaskRunsModel::create([
            'task_key' => "announcement:{$announcement->uuid}",
            'task_type' => 'announcement',
            'reference_id' => $announcement->id,
            'cron_expression' => $announcement->cron_expression,
            'status' => 'running',
            'started_at' => now(),
        ]);

        try {
            // app(AnnouncementsSendService::class)->process() never reads its $data argument --
            // it only uses $model -- so it's safe to call directly here, reusing
            // 100% of the existing CSV/recipient-resolution/dispatch logic.
            app(AnnouncementsSendService::class)->process([], $announcement);

            if ($announcement->is_recurring && $announcement->cron_expression) {
                $nextRunAt = (new CronExpression($announcement->cron_expression))
                    ->getNextRunDate('now', 0, false, config('app.timezone'));

                // app(AnnouncementsSendService::class)->process() just set status='sent' -- for a
                // recurring announcement that's overwritten right back to 'scheduled'
                // with the next occurrence, so it never permanently lands on 'sent'.
                $announcement->update([
                    'status' => 'scheduled',
                    'next_run_at' => $nextRunAt,
                ]);
            }

            $run->update([
                'status' => 'completed',
                'completed_at' => now(),
                'duration_ms' => max(0, (int) (microtime(true) * 1000) - $startedAtMs),
            ]);
        } catch (\Throwable $e) {
            $run->update([
                'status' => 'failed',
                'completed_at' => now(),
                'duration_ms' => max(0, (int) (microtime(true) * 1000) - $startedAtMs),
                'error_message' => $e->getMessage(),
            ]);

            AppLog::error('Announcements', 'due.failed', 'A due announcement failed to send', ['announcement_id' => (int) $announcement->id] + AppLog::reason($e));
        }
    }
}
