<?php

namespace App\Modules\Kernel\System\ScheduledTasks\Services;

use App\Modules\Kernel\System\ScheduledTasks\ScheduledTaskRunsModel;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\Log;

/**
 * Wraps a Schedule Event's before()/onSuccess()/onFailure() hooks so every
 * firing of the app's cron schedule gets a scheduled_task_runs row -- the
 * same "wrap the existing entry, don't rewrite it" approach Queue's
 * QueueHistoryListener uses for queue events. See docs/module-patterns.md.
 */
class TrackScheduledEventService
{
    public function track(Event $event, string $taskKey, string $taskType = 'command', ?int $referenceId = null): Event
    {
        $startedAtMs = null;

        $event->before(function () use ($taskKey, $taskType, $referenceId, $event, &$startedAtMs) {
            $startedAtMs = (int) (microtime(true) * 1000);
            ScheduledTaskRunsModel::create([
                'task_key' => $taskKey,
                'task_type' => $taskType,
                'reference_id' => $referenceId,
                'cron_expression' => $event->getExpression(),
                'status' => 'running',
                'started_at' => now(),
            ]);
        });

        $event->onSuccess(function () use ($taskKey, &$startedAtMs) {
            $this->finish($taskKey, 'completed', $startedAtMs);
        });

        $event->onFailure(function () use ($taskKey, &$startedAtMs) {
            $this->finish($taskKey, 'failed', $startedAtMs);
        });

        return $event;
    }

    protected function finish(string $taskKey, string $status, ?int $startedAtMs): void
    {
        try {
            $run = ScheduledTaskRunsModel::where('task_key', $taskKey)
                ->where('status', 'running')
                ->orderByDesc('id')
                ->first();

            if (! $run) {
                return;
            }

            $durationMs = $startedAtMs !== null ? max(0, (int) (microtime(true) * 1000) - $startedAtMs) : null;

            $run->update([
                'status' => $status,
                'completed_at' => now(),
                'duration_ms' => $durationMs,
            ]);
        } catch (\Throwable $e) {
            Log::error("TrackScheduledEventService: failed to finalize run for {$taskKey}: ".$e->getMessage());
        }
    }
}
