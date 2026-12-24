<?php

namespace App\Modules\Kernel\System\Queue;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Bus\PendingDispatch;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * BaseQueueJob
 *
 * Base class for all queue jobs in the system.
 *
 * Jobs extending this class:
 *   1. Define `protected string $queueJobTypeKey = 'module.action';`
 *   2. Implement `public function execute(): void { ... }` with business logic
 *   3. Implement `public function getDispatchData(): array` for job reconstruction
 *   4. Optionally override `getRunPayload()` for dashboard-friendly metadata
 *   5. Optionally implement `public function failed(\Throwable $e): void` for
 *      side-effects when the job is permanently failed (e.g. update related records).
 *
 * DO NOT set `public int $tries` or `public int $backoff` in job subclasses.
 * These values are injected at dispatch time from the QueueJobTypesModel registry
 * (QueueSeederData.json). The DB is the single source of truth for retry config.
 *
 * All run tracking (PENDING → RUNNING → COMPLETED / FAILED) is handled automatically
 * by QueueHistoryListener. No manual tracking calls needed in execute().
 *
 * Example:
 *   class GenerateReportJob extends BaseQueueJob {
 *       protected string $queueJobTypeKey = 'report.generate';
 *
 *       public function __construct(private readonly int $reportId) {}
 *
 *       public function execute(): void {
 *           ReportService::generate($this->reportId);
 *       }
 *
 *       public function getDispatchData(): array {
 *           return ['reportId' => $this->reportId];
 *       }
 *   }
 */
abstract class BaseQueueJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** The registered job type key (e.g. 'notification.send', 'log.activity') */
    protected string $queueJobTypeKey = '';

    /**
     * UUID generated at dispatch time.
     * Links the queued job across all queue events (JobQueued → JobProcessed/Failed)
     * to the queue_job_runs / queue_job_logs rows without relying on the driver ID,
     * which differs between Redis and database backends.
     */
    public string $trackingUuid = '';

    /** Auth user ID captured at dispatch time — stored in queue_job_runs.dispatched_by_id. */
    public ?int $dispatchedById = null;

    /** X-Request-ID from the HTTP request that triggered dispatch — enables request-to-job tracing. */
    public ?string $requestId = null;

    /**
     * Override Dispatchable::dispatch() to inject three things before the job
     * is serialized into the queue:
     *
     *   1. Tracking metadata  (trackingUuid, dispatchedById, requestId)
     *   2. Retry config       ($tries, $backoff) from QueueJobTypesModel — keeps
     *                          the registry as the single source of truth, same as
     *                          the old PriorityDatabaseQueue driver did.
     *   3. Named queue        ($queue) from the job type's default_queue column,
     *                          so priority routing via `queue:work --queue=high,...`
     *                          works without changes to individual job classes.
     */
    public static function dispatch(...$arguments): PendingDispatch
    {
        $job = new static(...$arguments);

        // Inject retry + queue config from registry
        try {
            $jobType = QueueJobTypesModel::where('job_class', static::class)->first();
            if ($jobType) {
                $job->tries = (int) $jobType->max_retries;
                $job->backoff = (int) $jobType->retry_backoff_seconds;
                $job->queue = $jobType->default_queue;
            }
        } catch (\Throwable) {
            // Registry unavailable (tests, first-boot) — class defaults apply
        }

        // Inject dispatch-time tracing metadata
        $job->trackingUuid = (string) Str::uuid();
        $job->dispatchedById = auth()->check() ? auth()->id() : null;
        $job->requestId = (! app()->runningInConsole() && request()->hasHeader('X-Request-ID'))
            ? request()->header('X-Request-ID')
            : null;

        return new PendingDispatch($job);
    }

    /**
     * Child classes implement this with their business logic.
     */
    abstract public function execute(): void;

    /**
     * Return the full data needed to reconstruct this job.
     * Stored in queue_job_runs.dispatch_data as JSON.
     */
    public function getDispatchData(): array
    {
        return [];
    }

    /**
     * Return the full data for the dashboard run record.
     * Defaults to getDispatchData() so every job exposes its complete context
     * without needing an override. Subclasses may override to merge in extra fields:
     *   return array_merge($this->getDispatchData(), ['resolved_name' => ...]);
     */
    public function getRunPayload(): ?array
    {
        return $this->getDispatchData() ?: null;
    }

    /**
     * Return the job type key for driver lookup.
     */
    public function getQueueJobTypeKey(): string
    {
        return $this->queueJobTypeKey;
    }

    /**
     * Laravel's entry point. Simply delegates to execute().
     * QueueHistoryListener handles all status tracking externally.
     */
    final public function handle(): void
    {
        $this->execute();
    }
}
