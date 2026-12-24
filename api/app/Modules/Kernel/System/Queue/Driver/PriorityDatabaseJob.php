<?php

namespace App\Modules\Kernel\System\Queue\Driver;

use Illuminate\Queue\Jobs\DatabaseJob;

/**
 * PriorityDatabaseJob
 *
 * Wraps a job pulled from queue_job_runs. Overrides delete/release/fail
 * to update the row in place instead of deleting it.
 */
class PriorityDatabaseJob extends DatabaseJob
{
    /**
     * Override: mark COMPLETED instead of deleting.
     * Laravel calls this after a successful job execution.
     */
    public function delete()
    {
        // Call grandparent (Job::delete) to set the deleted flag, but skip DatabaseJob::delete
        // which would call deleteReserved (we override that on the queue anyway)
        $this->deleted = true;

        $this->database->deleteReserved($this->queue, $this->job->id);
    }

    /**
     * Override: update same row back to PENDING instead of delete+reinsert.
     * Laravel calls this when a job fails but has retries remaining.
     */
    public function release($delay = 0)
    {
        $payload = $this->payload();
        $maxTries = (int) ($payload['maxTries'] ?? $payload['tries'] ?? 0);

        if ($maxTries > 0 && $this->attempts() >= $maxTries) {
            $this->fail(new \RuntimeException('Max retry attempts exceeded'));

            return;
        }

        $this->released = true;

        $this->database->deleteAndRelease($this->queue, $this, $delay);
    }

    /**
     * Override: mark FAILED with error details.
     * Laravel calls this when a job permanently fails.
     */
    public function markAsFailed()
    {
        parent::markAsFailed();

        $this->database->getDatabase()
            ->table($this->database->getTable())
            ->where('id', $this->job->id)
            ->update([
                'status' => 'FAILED',
                'failed_at' => now(),
            ]);
    }

    /**
     * Override fail to capture error details into the run record.
     */
    public function fail($e = null)
    {
        // Guard against double-processing — must be checked before markAsFailed()
        // because parent::markAsFailed() sets $this->failed = true.
        if ($this->hasFailed()) {
            return;
        }

        $this->markAsFailed();

        if ($e) {
            $this->database->getDatabase()
                ->table($this->database->getTable())
                ->where('id', $this->job->id)
                ->update([
                    'error_message' => mb_substr($e->getMessage(), 0, 2000),
                    'error_trace' => mb_substr($e->getTraceAsString(), 0, 5000),
                ]);
        }

        // Resolve and call the job's failed() method if it exists
        $payload = $this->payload();
        if (isset($payload['data']['command'])) {
            $command = QueuedCommand::from($payload['data']['command']);
            if ($command && method_exists($command, 'failed')) {
                $command->failed($e);
            }
        }

        // Archive the fully-updated FAILED row to queue_job_logs and remove from live table
        $this->database->archiveToLogs($this->job->id);
    }

    /**
     * Check if already marked as failed to prevent double-processing.
     */
    public function hasFailed(): bool
    {
        return $this->failed ?? false;
    }
}
