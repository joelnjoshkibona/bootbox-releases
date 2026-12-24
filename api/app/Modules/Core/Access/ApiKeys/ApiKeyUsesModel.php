<?php

namespace App\Modules\Core\Access\ApiKeys;

use Illuminate\Database\Eloquent\Model;

/** one call made with a key (the logs connection), with the status its caller received. */
class ApiKeyUsesModel extends Model
{
    protected $table = 'api_key_uses';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['created_at' => 'datetime'];

    public function getConnectionName()
    {
        return 'logs_'.env('DB_DRIVER', 'sqlite');
    }
}
