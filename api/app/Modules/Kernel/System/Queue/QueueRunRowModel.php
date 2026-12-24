<?php

namespace App\Modules\Kernel\System\Queue;

use App\Modules\Kernel\System\Queue\Services\QueueRunPresenter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * A READ-ONLY row of the queue's run history: live runs (queue_job_runs: PENDING, RUNNING) and finished ones
 * (queue_job_logs: COMPLETED, FAILED) as one list, so a status filter, a search, a sort and a page work across both.
 *
 * The two tables have separate id sequences, so a row is identified by its uuid (the tracking uuid, which the archive
 * keeps). Only the light columns of the list are selected (no payload, trace or raw payload): the details read the real
 * tables.
 */
class QueueRunRowModel extends Model
{
    public const LIVE_STATUSES = ['PENDING', 'RUNNING'];

    public const FINISHED_STATUSES = ['COMPLETED', 'FAILED'];

    public const VIEW = 'queue_runs';

    protected $table = self::VIEW;

    protected $primaryKey = 'uuid';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $guarded = [];

    protected $casts = [
        'attempts' => 'integer',
        'duration_ms' => 'integer',
        'created_at' => 'integer',
        'has_payload' => 'boolean',
        'dispatch_data' => 'array',
        'queued_at' => 'datetime',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    private const COLUMNS = [
        'uuid', 'queue', 'queue_job_type_id', 'channel', 'status', 'attempts', 'duration_ms', 'queued_at', 'started_at',
        'completed_at', 'failed_at', 'error_message', 'request_id', 'dispatched_by_id', 'reference_type', 'reference_id', 'created_at',
        'dispatch_data',
    ];

    public function getConnectionName()
    {
        return 'logs_'.env('DB_DRIVER', 'sqlite');
    }

    public function jobType(): BelongsTo
    {
        return $this->belongsTo(QueueJobTypesModel::class, 'queue_job_type_id');
    }

    /**
     * The run history over the tables that can hold the given statuses (null = every status): the live table, the archive, or both.
     *
     * @param  string[]|null  $statuses
     */
    public static function history(?array $statuses = null): Builder
    {
        $statuses = $statuses === null ? null : array_values(array_filter($statuses));
        $live = $statuses === null || $statuses === [] || array_intersect($statuses, self::LIVE_STATUSES) !== [];
        $finished = $statuses === null || $statuses === [] || array_intersect($statuses, self::FINISHED_STATUSES) !== [];

        $connection = DB::connection('logs_'.env('DB_DRIVER', 'sqlite'));
        $liveRows = $connection->table(QueueJobRunsModel::TABLE)->select(self::COLUMNS)
            ->selectRaw('NULL as retried_by_uuid')
            ->selectRaw('CASE WHEN raw_payload IS NULL THEN 0 ELSE 1 END as has_payload');
        $archived = $connection->table(QueueJobLogsModel::TABLE)->select(self::COLUMNS)
            ->selectRaw('retried_by_uuid')
            ->selectRaw('CASE WHEN raw_payload IS NULL THEN 0 ELSE 1 END as has_payload');

        $union = match (true) {
            $live && $finished => $liveRows->unionAll($archived),
            $live => $liveRows,
            default => $archived,
        };

        return (new static)->newQuery()->fromSub($union, self::VIEW);
    }

    /** A row serializes as the API shape (QueueRunPresenter), so the list trait returns it as is. */
    public function toArray()
    {
        return QueueRunPresenter::row($this);
    }

    /** A run can be retried when it failed, was not retried yet, kept its payload and its job type is active. */
    public function canRetry(): bool
    {
        return $this->status === 'FAILED' && ! $this->retried_by_uuid && $this->has_payload && (bool) $this->jobType?->is_active;
    }
}
