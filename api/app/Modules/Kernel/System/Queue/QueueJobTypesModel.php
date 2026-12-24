<?php

namespace App\Modules\Kernel\System\Queue;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * QueueJobTypesModel
 *
 * Registry of all job types in the system.
 * Each record maps a unique key to a concrete job class.
 */
class QueueJobTypesModel extends Model
{
    const MODULE = 'QueueManager';

    const TABLE = 'queue_job_types';

    protected $table = self::TABLE;

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $guarded = [];

    protected $casts = [
        'is_active' => 'boolean',
        'is_dispatchable' => 'boolean',
        'max_retries' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function getConnectionName()
    {
        return 'logs_'.env('DB_DRIVER', 'sqlite');
    }

    // ── Relationships ──

    public function runs(): HasMany
    {
        return $this->hasMany(QueueJobRunsModel::class, 'queue_job_type_id');
    }

    // ── Scopes ──

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeDispatchable($query)
    {
        return $query->where('is_dispatchable', true)->where('is_active', true);
    }

    public function scopeByKey($query, string $key)
    {
        return $query->where('key', $key);
    }
}
