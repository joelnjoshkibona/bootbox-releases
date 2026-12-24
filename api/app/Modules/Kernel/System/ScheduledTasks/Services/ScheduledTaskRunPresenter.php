<?php

namespace App\Modules\Kernel\System\ScheduledTasks\Services;

use App\Modules\Kernel\System\ScheduledTasks\ScheduledTaskRunsModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** How a scheduled task run reads in the API (list and details). */
class ScheduledTaskRunPresenter
{
    public const STATUS_LABELS = ['running' => 'Running', 'completed' => 'Completed', 'failed' => 'Failed'];

    private const SHORT_ERROR = 160;

    /**
     * The runs as list rows. A command is named by its task key; a module's own run by its record (ScheduledRunSources).
     *
     * @param  Collection<int, ScheduledTaskRunsModel>  $runs
     * @return array<int, array<string, mixed>>
     */
    public static function rows(Collection $runs): array
    {
        $titles = [];
        foreach (ScheduledRunSources::all() as $type => $source) {
            $titles[$type] = $source->titles($runs->where('task_type', $type)->pluck('reference_id')->filter()->map(fn ($id) => (int) $id)->all());
        }

        return $runs->map(fn (ScheduledTaskRunsModel $run) => self::row($run, $titles[$run->task_type][$run->reference_id] ?? null))->values()->all();
    }

    /** @return array<string, mixed> */
    public static function row(ScheduledTaskRunsModel $run, ?string $title = null): array
    {
        return [
            'id' => $run->id,
            'task_key' => $run->task_key,
            'task_type' => $run->task_type,
            'name' => $run->task_type === 'command' ? Str::after($run->task_key, 'command:') : ($title ?? $run->task_key),
            'cron_expression' => $run->cron_expression,
            'schedule' => $run->cron_expression ? CronDescription::describe($run->cron_expression) : null,
            'status' => $run->status,
            'started_at' => $run->started_at?->toIso8601String(),
            'completed_at' => $run->completed_at?->toIso8601String(),
            'duration_ms' => $run->duration_ms,
            'error_message' => self::shortError($run->error_message),
            'has_output' => trim((string) $run->output) !== '',
        ];
    }

    public static function shortError(?string $message): ?string
    {
        if ($message === null || trim($message) === '') {
            return null;
        }

        return Str::limit(trim(strtok($message, "\n")), self::SHORT_ERROR);
    }
}
