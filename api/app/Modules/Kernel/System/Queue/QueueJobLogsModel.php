<?php

namespace App\Modules\Kernel\System\Queue;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * QueueJobLogsModel
 *
 * Permanent archive of terminal (COMPLETED / FAILED) job runs.
 * Rows are moved here inline by PriorityDatabaseQueue::archiveToLogs()
 * immediately when a job reaches a terminal state, keeping queue_job_runs
 * perpetually small.
 */
class QueueJobLogsModel extends Model
{
    const MODULE = 'QueueManager';

    const TABLE = 'queue_job_logs';

    protected $table = self::TABLE;

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $guarded = [];

    // created_at/updated_at are Unix integers (Laravel queue convention)
    public $timestamps = false;

    protected $casts = [
        'payload' => 'array',
        'dispatch_data' => 'array',
        'result' => 'array',
        'attempts' => 'integer',
        'duration_ms' => 'integer',
        'priority' => 'integer',
        'available_at' => 'integer',
        'reserved_at' => 'integer',
        'created_at' => 'integer',
        'updated_at' => 'integer',
        'queued_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'failed_at' => 'datetime',
        // Naive (no-tz) string written via RequestContext::getOccurredAt() --
        // see ErrorLogsModel's identical cast/comment.
        'occurred_at' => 'datetime',
    ];

    public function getConnectionName()
    {
        return 'logs_'.env('DB_DRIVER', 'sqlite');
    }

    // ── Relationships ──

    public function jobType(): BelongsTo
    {
        return $this->belongsTo(QueueJobTypesModel::class, 'queue_job_type_id');
    }

    /**
     * Get the user who dispatched this job.
     * Cross-database: users are in the main DB.
     */
    public function getDispatcher()
    {
        if (! $this->dispatched_by_id) {
            return null;
        }

        return \DB::connection()
            ->table('users')
            ->where('id', $this->dispatched_by_id)
            ->select(['id', 'name', 'email'])
            ->first();
    }
}
