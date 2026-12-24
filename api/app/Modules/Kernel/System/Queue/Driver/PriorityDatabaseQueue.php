<?php

namespace App\Modules\Kernel\System\Queue\Driver;

use App\Modules\Kernel\System\Queue\BaseQueueJob;
use App\Modules\Kernel\System\Queue\QueueJobTypesModel;
use App\Platform\Support\RequestContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Queue\Jobs\DatabaseJobRecord;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * PriorityDatabaseQueue
 *
 * Custom queue driver that uses queue_job_runs as the job store with
 * channel-based priority ordering. Extends Laravel's DatabaseQueue
 * so the standard worker (`php artisan queue:work`) works unchanged.
 *
 * Key differences from Laravel's DatabaseQueue:
 * - pushToDatabase() inserts with channel, priority, dispatch_data, and job type metadata
 * - getNextAvailableJob() orders by channel_priority, then job priority, then FIFO
 * - deleteReserved() marks COMPLETED instead of deleting the row
 * - release() updates the same row back to PENDING instead of delete+reinsert
 * - markJobAsReserved() also sets status=RUNNING and started_at
 */
class PriorityDatabaseQueue extends DatabaseQueue
{
    /**
     * Override: build the database record with our priority fields.
     *
     * Laravel calls this from pushToDatabase(). We add our custom columns
     * while keeping the standard ones Laravel expects.
     */
    protected function buildDatabaseRecord($queue, $payload, $availableAt, $attempts = 0)
    {
        // Decode payload to extract the job class for type lookup
        $payloadData = json_decode($payload, true);
        $jobClass = $payloadData['displayName'] ?? $payloadData['job'] ?? null;

        // Look up job type from registry
        $jobType = null;
        if ($jobClass) {
            $jobType = QueueJobTypesModel::where('job_class', $jobClass)->first();
        }

        // Extract dispatch_data from the serialized command if it's a BaseQueueJob.
        // Also inject maxTries/backoff from the job type config so individual job
        // classes don't need to duplicate those values as hardcoded properties.
        $dispatchData = null;
        $runPayload = null;
        if (isset($payloadData['data']['command'])) {
            $command = QueuedCommand::from($payloadData['data']['command']);
            if ($command instanceof BaseQueueJob) {
                $dispatchData = method_exists($command, 'getDispatchData') ? $command->getDispatchData() : null;
                $runPayload = method_exists($command, 'getRunPayload') ? $command->getRunPayload() : null;
            }
        }

        // Inject retry config from the job type registry into the payload so Laravel's
        // worker honors the DB-configured values instead of job-class hardcoded ones.
        if ($jobType && isset($payloadData['data']['command'])) {
            if ($jobType->max_retries !== null) {
                $payloadData['maxTries'] = (int) $jobType->max_retries;
            }
            if ($jobType->retry_backoff_seconds !== null) {
                $payloadData['backoff'] = (int) $jobType->retry_backoff_seconds;
            }
            $payload = json_encode($payloadData);
        }

        return [
            // Laravel standard columns
            'queue' => $queue,
            'payload' => $payload,
            'attempts' => $attempts,
            'reserved_at' => null,
            'available_at' => $availableAt,
            'created_at' => $this->currentTime(),

            // Our custom columns
            'queue_job_type_id' => $jobType?->id,
            'status' => 'PENDING',
            'channel' => $jobType?->default_queue ?? $queue,
            'priority' => $jobType?->default_priority ?? 5,
            'channel_priority' => $jobType?->channel_priority ?? 5,
            'dispatch_data' => $dispatchData ? json_encode($dispatchData) : null,
            'queued_at' => now(),
            'uuid' => Str::uuid()->toString(),

            // Human-readable payload summary for the dashboard
            'result' => $runPayload ? json_encode($runPayload) : null,

            // Trace: link this job to the HTTP request that dispatched it
            'request_id' => RequestContext::getRequestId() ?? request()?->header('X-Request-ID'),
            'event_sequence' => RequestContext::nextSequence(),
            'occurred_at' => RequestContext::getOccurredAt(),
            'dispatched_by_id' => auth()->id(),
        ];
    }

    /**
     * Override: get the next job ordered by channel priority, then job priority, then FIFO.
     */
    protected function getNextAvailableJob($queue)
    {
        $job = $this->database->table($this->table)
            ->lock($this->getLockForPopping())
            ->where(function ($query) {
                $this->isAvailable($query);
                $this->isReservedButExpired($query);
            })
            ->orderBy('channel_priority', 'asc')
            ->orderBy($this->table.'.priority', 'asc')
            ->orderBy($this->table.'.id', 'asc')
            ->first();

        return $job ? new DatabaseJobRecord((object) $job) : null;
    }

    /**
     * Override: when marking as reserved, also set status=RUNNING and started_at.
     */
    protected function markJobAsReserved($job)
    {
        $this->database->table($this->table)->where('id', $job->id)->update([
            'reserved_at' => $job->touch(),
            'attempts' => $job->increment(),
            'status' => 'RUNNING',
            'started_at' => now(),
        ]);

        return $job;
    }

    /**
     * Override: mark COMPLETED and immediately archive the row to queue_job_logs.
     */
    public function deleteReserved($queue, $id)
    {
        $this->database->transaction(function () use ($id) {
            $row = $this->database->table($this->table)->lockForUpdate()->find($id);
            if ($row) {
                $durationMs = null;
                if ($row->started_at) {
                    $startedAt = Carbon::parse($row->started_at);
                    $durationMs = (int) abs(now()->diffInMilliseconds($startedAt));
                }

                $this->database->table($this->table)->where('id', $id)->update([
                    'status' => 'COMPLETED',
                    'completed_at' => now(),
                    'duration_ms' => $durationMs,
                    'reserved_at' => null,
                ]);
            }
        });

        $this->archiveToLogs($id);
    }

    /**
     * Atomically copy a terminal job row to queue_job_logs and delete it from the live table.
     * The transaction ensures the DELETE only runs if the INSERT succeeds.
     */
    public function archiveToLogs(int $id): void
    {
        $this->database->transaction(function () use ($id) {
            $row = $this->database->table($this->table)->lockForUpdate()->find($id);
            if ($row) {
                $this->insertIntoLogs((array) $row);
                $this->database->table($this->table)->where('id', $id)->delete();
            }
        });
    }

    /**
     * Keeps the run's id in the logs. QueueHistoryListener also writes to queue_job_logs and lets the table pick the id, so
     * an id of the live table can already be taken there: the log then gets a new id instead of failing, and the live row
     * is still removed (without this the archive failed on a duplicate key and the finished job stayed in the live table).
     *
     * @param  array<string, mixed>  $row
     */
    private function insertIntoLogs(array $row): void
    {
        try {
            $this->database->transaction(fn () => $this->database->table('queue_job_logs')->insert($row), 1);
        } catch (UniqueConstraintViolationException) {
            unset($row['id']);
            $this->database->table('queue_job_logs')->insert($row);
        }
    }

    /**
     * Override: update same row back to PENDING instead of delete + reinsert.
     */
    public function deleteAndRelease($queue, $job, $delay)
    {
        $this->database->transaction(function () use ($job, $delay) {
            $id = $job->getJobId();
            $record = $job->getJobRecord();

            if ($this->database->table($this->table)->lockForUpdate()->find($id)) {
                $this->database->table($this->table)->where('id', $id)->update([
                    'status' => 'PENDING',
                    'reserved_at' => null,
                    'available_at' => $this->availableAt($delay),
                    'next_retry_at' => now()->addSeconds($delay),
                    'attempts' => $record->attempts,
                ]);
            }
        });
    }

    /**
     * Override: release updates the same row instead of creating a new one.
     */
    public function release($queue, $job, $delay)
    {
        // Instead of pushToDatabase (which inserts a new row),
        // we update the existing row in deleteAndRelease.
        // This method is only called from deleteAndRelease in the parent,
        // but we override deleteAndRelease entirely, so this is a safety fallback.
        return $this->pushToDatabase($queue, $job->payload, $delay, $job->attempts);
    }

    /**
     * Override: size counts PENDING jobs (not all rows).
     */
    public function size($queue = null)
    {
        return $this->database->table($this->table)
            ->where('status', 'PENDING')
            ->count();
    }

    /**
     * Override: check availability by status instead of just reserved_at.
     */
    protected function isAvailable($query)
    {
        $query->where(function ($query) {
            $query->where($this->table.'.status', 'PENDING')
                ->whereNull($this->table.'.reserved_at')
                ->where($this->table.'.available_at', '<=', $this->currentTime());
        });
    }

    /**
     * Override: reserved but expired — check RUNNING status with timeout.
     */
    protected function isReservedButExpired($query)
    {
        $expiration = Carbon::now()->subSeconds($this->retryAfter)->getTimestamp();

        $query->orWhere(function ($query) use ($expiration) {
            $query->where($this->table.'.status', 'RUNNING')
                ->where($this->table.'.reserved_at', '<=', $expiration);
        });
    }

    /**
     * Override: marshal with our custom PriorityDatabaseJob.
     */
    protected function marshalJob($queue, $job)
    {
        return new PriorityDatabaseJob(
            $this->container,
            $this,
            $this->markJobAsReserved($job),
            $this->connectionName,
            $queue,
        );
    }

    /**
     * Expose the database connection for PriorityDatabaseJob.
     */
    public function getDatabase()
    {
        return $this->database;
    }

    /**
     * Expose the table name for PriorityDatabaseJob.
     */
    public function getTable(): string
    {
        return $this->table;
    }

    /**
     * Override: clear only PENDING jobs.
     */
    public function clear($queue = null)
    {
        return $this->database->table($this->table)
            ->where('status', 'PENDING')
            ->delete();
    }
}
