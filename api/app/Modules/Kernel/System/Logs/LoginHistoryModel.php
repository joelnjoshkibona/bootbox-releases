<?php

namespace App\Modules\Kernel\System\Logs;

use Illuminate\Database\Eloquent\Model;

class LoginHistoryModel extends Model
{
    public const MODULE = 'LoginHistory';

    public const TABLE = 'login_history';

    protected $table = self::TABLE;

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $guarded = [];

    protected $casts = [
        // Raw column is a naive (no-tz) string written via
        // RequestContext::getOccurredAt() -- see ErrorLogsModel's identical
        // cast/comment for why this is required, not optional.
        'occurred_at' => 'datetime',
    ];

    public function getConnectionName()
    {
        return 'logs_'.env('DB_DRIVER', 'sqlite');
    }
}
