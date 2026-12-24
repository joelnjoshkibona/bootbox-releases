<?php

namespace App\Modules\Core\Offline\Sync;

use Illuminate\Database\Eloquent\Model;

class SyncKeysModel extends Model
{
    protected $table = 'sync_keys';

    protected $guarded = [];

    public $timestamps = false;

    protected $casts = ['result' => 'array', 'created_at' => 'datetime'];
}
