<?php

namespace App\Modules\Kernel\Places\LocationTypes;

use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class LocationTypesModel extends BaseModel
{
    use BelongsToOrganization, HasFactory, SoftDeletes;

    /** System rows keep organization_id NULL and are shared by every organization. */
    protected static bool $sharesNullOrganizationRows = true;

    public const MODULE = 'LocationTypes';

    public const TABLE = 'location_types';

    protected $table = self::TABLE;

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return LocationTypesFactory::new();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class, 'created_by_id', 'id'
        );
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class, 'updated_by_id', 'id'
        );
    }

    public function locations()
    {
        return $this->hasMany(LocationsModel::class, 'location_type_id');
    }
}
