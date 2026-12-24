<?php

namespace App\Modules\Kernel\System\Queue\Services;

use App\Modules\Kernel\System\Queue\BaseQueueJob;
use App\Modules\Kernel\System\Queue\Driver\QueuedCommand;
use App\Modules\Kernel\System\Queue\QueueJobLogsModel;
use App\Modules\Kernel\System\Queue\QueueJobRunsModel;
use App\Platform\Support\Helpers;
use Illuminate\Support\Str;

/**
 * POST /queue-manager/runs/{uuid}/retry (QueueManager.create): retries a permanently failed run by re-dispatching it from
 * the archived payload.
 *
 * With the Redis driver, failed jobs are moved to queue_job_logs (via QueueHistoryListener). The raw Redis payload stored in
 * raw_payload contains the fully-serialized job command, so we can reconstruct the exact original job and dispatch a fresh
 * run. The clone is given a fresh trackingUuid/dispatchedById/requestId explicitly (not via __clone(), which would also
 * fire during Laravel's internal clone-before-serialize on every normal dispatch and desync the tracking row from the
 * queued payload).
 *
 * A failed run is retried once: the new run's uuid is kept on it (retried_by_uuid) and a second retry is refused (409).
 */
class QueueJobRetryService
{
    public function execute(array $params): array
    {
        $uuid = (string) $params['uuid'];

        // FAILED jobs live in queue_job_logs after archival by QueueHistoryListener
        $log = QueueJobLogsModel::with('jobType')->where('uuid', $uuid)->first();

        if (! $log) {
            // A run that is still live (pending or running) has not failed: refuse it as such rather than as unknown.
            return QueueJobRunsModel::query()->where('uuid', $uuid)->exists()
                ? Helpers::error(__('messages.queue_job_not_failed'), 422)
                : Helpers::error(__('messages.queue_job_not_found'), 404);
        }

        if ($log->status !== 'FAILED') {
            return Helpers::error(__('messages.queue_job_not_failed'), 422);
        }

        if ($log->retried_by_uuid) {
            return Helpers::error(__('messages.queue_job_already_retried'), 409, ['retried_by_uuid' => $log->retried_by_uuid]);
        }

        $jobType = $log->jobType;

        if (! $jobType || ! $jobType->is_active) {
            return Helpers::error(__('messages.queue_job_inactive'), 422);
        }

        if (empty($log->raw_payload)) {
            return Helpers::error(__('messages.queue_job_no_payload'), 422);
        }

        try {
            $payloadArray = json_decode($log->raw_payload, true);
            $serialized = $payloadArray['data']['command'] ?? null;

            if (! $serialized) {
                return Helpers::error(__('messages.queue_job_bad_payload'), 500);
            }

            $command = QueuedCommand::from($serialized);

            if (! $command instanceof BaseQueueJob) {
                return Helpers::error(__('messages.queue_job_not_valid'), 500);
            }

            // Fresh identity so the retry appears as a distinct row in history.
            $retry = clone $command;
            $retry->trackingUuid = (string) Str::uuid();
            $retry->dispatchedById = auth()->check() ? auth()->id() : null;
            $retry->requestId = (! app()->runningInConsole() && request()->hasHeader('X-Request-ID'))
                ? request()->header('X-Request-ID')
                : null;

            // Mark the failed run first: a queue that runs jobs inline (sync) could otherwise finish the retry before it is recorded.
            $log->update(['retried_by_uuid' => $retry->trackingUuid]);
            dispatch($retry);

            return Helpers::success([
                'status' => 'PENDING',
                'uuid' => $retry->trackingUuid,
                'retry_of' => $uuid,
            ], __('messages.queue_job_retry_ok'));
        } catch (\Throwable $e) {
            $log->update(['retried_by_uuid' => null]);

            return Helpers::error(__('messages.queue_job_retry_fail', ['error' => $e->getMessage()]), 500);
        }
    }
}
