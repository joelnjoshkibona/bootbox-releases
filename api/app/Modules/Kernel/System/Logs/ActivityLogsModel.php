<?php

namespace App\Modules\Kernel\System\Logs;

use App\Platform\Support\AppLog;
use Illuminate\Database\Eloquent\Model;

class ActivityLogsModel extends Model
{
    public const MODULE = 'ActivityLogs';

    public const TABLE = 'activity_logs';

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

    protected $guarded = [];

    // See ErrorLogsModel's identical cast for why this is needed -- occurred_at
    // is a naive (no-tz) string written via RequestContext::getOccurredAt();
    // casting it makes it serialize as real UTC ISO8601, like created_at.
    protected $casts = [
        'occurred_at' => 'datetime',
    ];

    /** An entry about a record names it, so its history is found by an index; a technical line has none. */
    protected static function booted(): void
    {
        static::creating(function (self $entry) {
            if ($entry->record_id !== null || $entry->type === AppLog::TYPE) {
                return;
            }
            foreach ([$entry->new_data, $entry->old_data] as $data) {
                $id = (is_array($data) ? $data : json_decode((string) $data, true))['id'] ?? null;
                if (is_scalar($id)) {
                    $entry->record_id = mb_substr((string) $id, 0, 64);

                    return;
                }
            }
        });
    }

    public function getConnectionName()
    {
        return 'logs_'.env('DB_DRIVER', 'sqlite');
    }

    /**
     * Get the user who created this activity log
     * Note: Users table is in main database, not logs database
     * Returns user data as an array instead of using eager-loading
     */
    public function getUser()
    {
        if (! $this->user_id) {
            return null;
        }

        return \DB::connection()
            ->table('users')
            ->where('id', $this->user_id)
            ->select(['id', 'name', 'email'])
            ->first();
    }
}
