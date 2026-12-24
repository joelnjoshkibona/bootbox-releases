<?php

namespace App\Modules\Kernel\System\Queue\Listeners;

use App\Modules\Kernel\System\Queue\BaseQueueJob;
use App\Modules\Kernel\System\Queue\Driver\QueuedCommand;
use App\Modules\Kernel\System\Queue\QueueJobTypesModel;
use Carbon\Carbon;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * QueueHistoryListener
 *
 * Bridges the Redis queue driver with the persistent history tables
 * (queue_job_runs / queue_job_logs). Because Redis is ephemeral, this
 * listener writes lifecycle events to the database so the Queue Manager
 * dashboard continues to show full job history, durations, error traces,
 * and dispatcher attribution — identical to the old PriorityDatabaseQueue.
 *
 * Lifecycle:
 *   JobQueued      → INSERT  queue_job_runs  (status = PENDING)
 *   JobProcessing  → UPDATE  queue_job_runs  (status = RUNNING)
 *   JobProcessed   → MOVE    queue_job_runs  → queue_job_logs  (COMPLETED)
 *   JobFailed      → MOVE    queue_job_runs  → queue_job_logs  (FAILED, raw_payload stored)
 *
 * Only BaseQueueJob instances are tracked; framework-internal jobs are ignored.
 */
class QueueHistoryListener
{
    private function conn(): string
    {
        return 'logs_'.env('DB_DRIVER', 'sqlite');
    }

    // ── JobQueued ─────────────────────────────────────────────────────────────

    public function handleJobQueued(JobQueued $event): void
    {
        if (! ($event->job instanceof BaseQueueJob)) {
            return;
        }

        $job = $event->job;
        $jobType = $this->resolveJobType(get_class($job));

        try {
            DB::connection($this->conn())->table('queue_job_runs')->insert([
                'uuid' => $job->trackingUuid,
                'queue' => $job->queue ?? ($jobType?->default_queue ?? 'default'),
                'queue_job_type_id' => $jobType?->id,
                'channel' => $jobType?->default_queue ?? 'default',
                'channel_priority' => $jobType?->channel_priority ?? 5,
                'priority' => $jobType?->default_priority ?? 5,
                'status' => 'PENDING',
                'payload' => json_encode($job->getRunPayload()),
                'dispatch_data' => json_encode($job->getDispatchData()),
                'attempts' => 0,
                'dispatched_by_id' => $job->dispatchedById,
                'request_id' => $job->requestId,
                'queued_at' => now(),
                'created_at' => time(),
                'updated_at' => time(),
            ]);
        } catch (\Throwable $e) {
            Log::error('[QueueHistory] JobQueued insert failed', [
                'uuid' => $job->trackingUuid,
                'class' => get_class($job),
                'error' => $e->getMessage(),
            ]);
        }
    }

    // ── JobProcessing ─────────────────────────────────────────────────────────

    public function handleJobProcessing(JobProcessing $event): void
    {
        $command = $this->extractCommand($event->job);
        if (! $command instanceof BaseQueueJob) {
            return;
        }

        try {
            DB::connection($this->conn())->table('queue_job_runs')
                ->where('uuid', $command->trackingUuid)
                ->update([
                    'status' => 'RUNNING',
                    'started_at' => now(),
                    'attempts' => $event->job->attempts(),
                    'updated_at' => time(),
                ]);
        } catch (\Throwable $e) {
            Log::error('[QueueHistory] JobProcessing update failed', [
                'uuid' => $command->trackingUuid,
                'error' => $e->getMessage(),
            ]);
        }
    }

    // ── JobProcessed ──────────────────────────────────────────────────────────

    public function handleJobProcessed(JobProcessed $event): void
    {
        $command = $this->extractCommand($event->job);
        if (! $command instanceof BaseQueueJob) {
            return;
        }

        $this->archiveRun(
            uuid: $command->trackingUuid,
            status: 'COMPLETED',
            attempts: $event->job->attempts(),
            completedAt: now(),
        );
    }

    // ── JobFailed ─────────────────────────────────────────────────────────────

    public function handleJobFailed(JobFailed $event): void
    {
        $command = $this->extractCommand($event->job);
        if (! $command instanceof BaseQueueJob) {
            return;
        }

        $this->archiveRun(
            uuid: $command->trackingUuid,
            status: 'FAILED',
            attempts: $event->job->attempts(),
            failedAt: now(),
            errorMessage: mb_substr($event->exception->getMessage(), 0, 65535),
            errorTrace: mb_substr($event->exception->getTraceAsString(), 0, 65535),
            rawPayload: $event->job->getRawBody(),
        );
    }

    // ── Internals ─────────────────────────────────────────────────────────────

    /**
     * Move a run row from queue_job_runs → queue_job_logs atomically.
     * Mirrors PriorityDatabaseQueue::archiveToLogs() behavior.
     */
    private function archiveRun(
        string $uuid,
        string $status,
        int $attempts,
        ?\DateTimeInterface $completedAt = null,
        ?\DateTimeInterface $failedAt = null,
        ?string $errorMessage = null,
        ?string $errorTrace = null,
        ?string $rawPayload = null,
    ): void {
        $conn = DB::connection($this->conn());
        $run = $conn->table('queue_job_runs')->where('uuid', $uuid)->first();

        if (! $run) {
            Log::warning('[QueueHistory] Run not found for archival', ['uuid' => $uuid, 'status' => $status]);

            return;
        }

        $startedAt = $run->started_at ? Carbon::parse($run->started_at) : now();
        $durationMs = (int) $startedAt->diffInMilliseconds(now());

        try {
            $conn->transaction(function () use (
                $conn, $run, $uuid, $status, $attempts,
                $completedAt, $failedAt, $errorMessage, $errorTrace, $rawPayload, $durationMs
            ) {
                $row = (array) $run;
                unset($row['id']); // bigIncrements auto-assigned in logs table

                $conn->table('queue_job_logs')->insert(array_merge($row, [
                    'status' => $status,
                    'attempts' => $attempts,
                    'completed_at' => $completedAt,
                    'failed_at' => $failedAt,
                    'error_message' => $errorMessage,
                    'error_trace' => $errorTrace,
                    'duration_ms' => $durationMs,
                    'raw_payload' => $rawPayload,
                    'updated_at' => time(),
                ]));

                $conn->table('queue_job_runs')->where('uuid', $uuid)->delete();
            });
        } catch (\Throwable $e) {
            Log::error('[QueueHistory] Archival transaction failed', [
                'uuid' => $uuid,
                'status' => $status,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Unserialize the job command object from the queue payload.
     * Returns null for any non-BaseQueueJob or malformed payloads.
     */
    private function extractCommand(mixed $queueJob): mixed
    {
        try {
            $data = $queueJob->payload()['data'] ?? [];
            if (empty($data['command'])) {
                return null;
            }

            return QueuedCommand::from($data['command']);
        } catch (\Throwable) {
            return null;
        }
    }

    private function resolveJobType(string $jobClass): ?QueueJobTypesModel
    {
        return QueueJobTypesModel::where('job_class', $jobClass)->first();
    }
}
