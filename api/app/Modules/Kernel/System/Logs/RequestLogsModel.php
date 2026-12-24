<?php

namespace App\Modules\Kernel\System\Logs;

use Illuminate\Database\Eloquent\Model;

class RequestLogsModel extends Model
{
    public const MODULE = 'RequestLogs';

    public const TABLE = 'request_logs';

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

    public function getConnectionName()
    {
        return 'logs_'.env('DB_DRIVER', 'sqlite');
    }

    protected $guarded = [];

    // See ErrorLogsModel's identical cast for why this is needed -- occurred_at
    // is a naive (no-tz) string written via RequestContext::getOccurredAt();
    // casting it makes it serialize as real UTC ISO8601, like created_at.
    protected $casts = [
        'occurred_at' => 'datetime',
    ];
}
