<?php

namespace App\Modules\Core\Approvals\RequestTypes;

use App\Modules\Core\Approvals\ApprovalDelegations\ApprovalDelegationsModel;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class RequestTypesModel extends BaseModel
{
    use BelongsToOrganization, HasFactory, SoftDeletes;

    public const MODULE = 'RequestTypes';

    public const TABLE = 'request_types';

    protected $table = self::TABLE;

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $casts = [
        'requires_approval' => 'boolean',
        'notify_settings' => 'array',
    ];

    public const SCOPE_ALL = 'all';

    public const SCOPE_LOCATION = 'location';

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return RequestTypesFactory::new();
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

    public function status()
    {
        return $this->belongsTo(StatusesModel::class, 'status_id');
    }

    public function requestTypeSteps()
    {
        return $this->hasMany(RequestTypeStepsModel::class, 'request_type_id');
    }

    public function requests()
    {
        return $this->hasMany(RequestsModel::class, 'request_type_id');
    }

    public function approvalDelegations()
    {
        return $this->belongsToMany(ApprovalDelegationsModel::class, 'approval_delegation_request_types', 'request_type_id', 'approval_delegation_id');
    }
}
