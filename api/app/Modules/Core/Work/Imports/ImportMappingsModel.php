<?php

namespace App\Modules\Core\Work\Imports;

use Illuminate\Database\Eloquent\Model;

/** A user's last column mapping for a module's import (header => field key, or null for "Don't import"). */
class ImportMappingsModel extends Model
{
    protected $table = 'import_mappings';

    protected $guarded = [];

    protected $casts = ['mapping' => 'array'];
}
