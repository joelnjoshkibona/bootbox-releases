<?php

namespace App\Modules\Kernel\System\Logs;

use Illuminate\Database\Eloquent\Model;

class ErrorLogsModel extends Model
{
    public const MODULE = 'ErrorLogs';

    public const TABLE = 'error_logs';

    protected $table = self::TABLE;

    //    // When primaryKeyType is "uuid"
    //    use HasUuids;
    //    protected $primaryKey = 'id';
    //    public $incrementing = false;
    //    protected $keyType = 'string';

    // When primaryKeyType is "autoincrement"
    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    //    // When primaryKeyType is "manual"
    //    protected $primaryKey = 'id';
    //    public $incrementing = false;
    //    protected $keyType = 'string';

    protected $casts = [
        'context' => 'array',
        // Raw column is a naive (no-tz) wall-clock string written via
        // RequestContext::getOccurredAt() -- casting it lets Eloquent parse
        // it in the app's configured timezone (same one it was written in)
        // and serialize it as UTC ISO8601 with a real offset, exactly like
        // created_at/updated_at already do. Without this, the frontend's
        // `new Date(...)` has no timezone marker to go on and only happens
        // to work when the browser's own timezone matches the server's.
        'occurred_at' => 'datetime',
    ];

    public $timestamps = true;

    public function getConnectionName()
    {
        return 'logs_'.env('DB_DRIVER', 'sqlite');
    }

    protected $guarded = [];
}
