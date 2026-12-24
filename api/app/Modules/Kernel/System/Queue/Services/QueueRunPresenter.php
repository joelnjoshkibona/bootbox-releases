<?php

namespace App\Modules\Kernel\System\Queue\Services;

use App\Modules\Kernel\System\Queue\QueueRunRowModel;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/** How a queue run reads in the API: the same row shape in the list, the details and a request log's queued jobs. */
class QueueRunPresenter
{
    public const STATUS_LABELS = ['PENDING' => 'Pending', 'RUNNING' => 'Running', 'COMPLETED' => 'Completed', 'FAILED' => 'Failed'];

    private const SHORT_ERROR = 160;

    /** @return array<string, mixed> */
    public static function row(QueueRunRowModel $run): array
    {
        return [
            'uuid' => $run->uuid,
            'job_type_key' => $run->jobType?->key,
            'job_type_label' => $run->jobType?->label,
            'queue' => $run->queue,
            'channel' => $run->channel,
            'status' => $run->status,
            'attempts' => (int) $run->attempts,
            'duration_ms' => $run->duration_ms,
            'queued_at' => self::iso($run->queued_at),
            'started_at' => self::iso($run->started_at),
            'completed_at' => self::iso($run->completed_at),
            'failed_at' => self::iso($run->failed_at),
            'error_message' => self::shortError($run->error_message),
            'request_id' => $run->request_id,
            'can_retry' => $run->canRetry(),
            'retried_by_uuid' => $run->retried_by_uuid,
            // the page a job's own record has (a report run's), which Queue opens instead of the job's details
            'page' => is_string($run->dispatch_data['page'] ?? null) ? $run->dispatch_data['page'] : null,
        ];
    }

    public static function iso(?CarbonInterface $at): ?string
    {
        return $at?->toIso8601String();
    }

    /** The first line of an error, cut to a length a table cell shows. */
    public static function shortError(?string $message): ?string
    {
        if ($message === null || trim($message) === '') {
            return null;
        }

        return Str::limit(trim(strtok($message, "\n")), self::SHORT_ERROR);
    }
}
