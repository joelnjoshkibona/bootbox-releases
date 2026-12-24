<?php

namespace App\Modules\Kernel\System\Drafts;

use Illuminate\Database\Eloquent\Model;

class DraftsModel extends Model
{
    public const TABLE = 'drafts';

    protected $table = self::TABLE;

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $guarded = [];

    protected $casts = [
        'payload' => 'array',
        'expires_at' => 'datetime',
    ];

    public function getConnectionName()
    {
        return 'logs_'.env('DB_DRIVER', 'sqlite');
    }
}
