<?php

namespace App\Modules\Kernel\System\ScheduledTasks;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * ScheduledTaskRunsModel
 *
 * Run history for the app's own cron schedule (bootstrap/app.php's
 * withSchedule() entries) plus dynamic recurring/one-time Announcements --
 * one row per firing. Mirrors QueueJobRunsModel's connection/casting
 * pattern; see docs/module-patterns.md.
 */
class ScheduledTaskRunsModel extends Model
{
    const MODULE = 'ScheduledTasks';

    const TABLE = 'scheduled_task_runs';

    protected $table = self::TABLE;

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $guarded = [];

    protected $casts = [
        'reference_id' => 'integer',
        'duration_ms' => 'integer',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /** each run has a uuid, which the archive knows it by */
    protected static function booted(): void
    {
        static::creating(fn (self $run) => $run->uuid ??= (string) Str::uuid());
    }

    public function getConnectionName()
    {
        return 'logs_'.env('DB_DRIVER', 'sqlite');
    }

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopeForTaskKey($query, string $taskKey)
    {
        return $query->where('task_key', $taskKey);
    }
}
