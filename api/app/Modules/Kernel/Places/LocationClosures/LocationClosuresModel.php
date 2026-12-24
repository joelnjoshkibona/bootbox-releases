<?php

namespace App\Modules\Kernel\Places\LocationClosures;

use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class LocationClosuresModel extends BaseModel
{
    use HasFactory;

    public const MODULE = 'LocationClosures';

    public const TABLE = 'location_closures';

    protected $table = self::TABLE;

    public $timestamps = false; // Closure tables typically don't need timestamps

    protected $primaryKey = ['ancestor_id', 'descendant_id'];

    public $incrementing = false;

    public function ancestor()
    {
        return $this->belongsTo(LocationsModel::class, 'ancestor_id');
    }

    public function descendant()
    {
        return $this->belongsTo(LocationsModel::class, 'descendant_id');
    }
}
