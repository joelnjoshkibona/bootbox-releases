<?php

namespace App\Modules\Kernel\System\Queue;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * QueueJobRunsModel
 *
 * Execution log for every job run in the system.
 * Persists after Laravel clears the jobs table.
 */
class QueueJobRunsModel extends Model
{
    const MODULE = 'QueueManager';

    const TABLE = 'queue_job_runs';

    protected $table = self::TABLE;

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $guarded = [];

    // created_at/updated_at are Unix integers (Laravel queue convention), not timestamps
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
     * Cross-database: users are in main DB.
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

    // ── Scopes ──

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopeFailed($query)
    {
        return $query->where('status', 'FAILED');
    }

    public function scopeRunning($query)
    {
        return $query->where('status', 'RUNNING');
    }

    public function scopeForType($query, int $typeId)
    {
        return $query->where('queue_job_type_id', $typeId);
    }

    public function scopeForReference($query, string $referenceType, $referenceId)
    {
        return $query->where('reference_type', $referenceType)
            ->where('reference_id', $referenceId);
    }
}
