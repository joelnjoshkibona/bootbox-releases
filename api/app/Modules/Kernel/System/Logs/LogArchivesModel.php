<?php

namespace App\Modules\Kernel\System\Logs;

use Illuminate\Database\Eloquent\Model;

/** One archive file: the entries of one log in one month (LogArchiveService). */
class LogArchivesModel extends Model
{
    public const MODULE = 'LogArchives';

    public const TABLE = 'log_archives';

    protected $table = self::TABLE;

    protected $guarded = [];

    protected $hidden = ['disk', 'path', 'sha256'];

    protected $casts = ['rows' => 'integer', 'bytes' => 'integer', 'restored_at' => 'datetime'];

    public function getConnectionName()
    {
        return 'logs_'.env('DB_DRIVER', 'sqlite');
    }
}
