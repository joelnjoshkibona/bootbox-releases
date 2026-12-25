<?php

namespace App\Modules\Core\Approvals\Requests;

use App\Modules\Core\Approvals\RequestApprovals\RequestApprovalsModel;
use App\Modules\Core\Approvals\RequestItems\RequestItemsModel;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class RequestsModel extends BaseModel
{
    use BelongsToOrganization, HasFactory, SoftDeletes;

    public const MODULE = 'Requests';

    public const TABLE = 'requests';

    protected $table = self::TABLE;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_IN_REVIEW = 'in_review';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_CANCELED = 'canceled';

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $casts = [
        'amount' => 'decimal:2',
        'current_step' => 'integer',
        'subject_id' => 'string', // a number or a uuid, whichever key the subject has
        'subject_meta' => 'array',
    ];

    /**
     * Rows of this model belong to a location. The application's shared
     * location scope reads this to restrict which of them the acting user
     * may fetch — lists and single-record fetches alike.
     */
    protected static bool $locationBearing = true;

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return RequestsFactory::new();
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

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function requestType()
    {
        return $this->belongsTo(RequestTypesModel::class, 'request_type_id');
    }

    public function requester()
    {
        return $this->belongsTo(UsersModel::class, 'requester_id');
    }

    public function location()
    {
        return $this->belongsTo(LocationsModel::class, 'location_id');
    }

    public function requestItems()
    {
        return $this->hasMany(RequestItemsModel::class, 'request_id');
    }

    public function requestApprovals()
    {
        return $this->hasMany(RequestApprovalsModel::class, 'request_id');
    }
}
