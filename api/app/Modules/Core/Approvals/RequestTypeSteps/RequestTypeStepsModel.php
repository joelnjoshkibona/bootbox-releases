<?php

namespace App\Modules\Core\Approvals\RequestTypeSteps;

use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class RequestTypeStepsModel extends BaseModel
{
    use HasFactory, SoftDeletes;

    public const MODULE = 'RequestTypeSteps';

    public const TABLE = 'request_type_steps';

    protected $table = self::TABLE;

    public const COMBINATOR_OR = 'or';

    public const COMBINATOR_AND = 'and';

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $casts = [
        'step_no' => 'integer',
        'approver_role_ids' => 'array',
        'approver_permission_ids' => 'array',
        'approver_user_ids' => 'array',
        'required_approvals' => 'integer',
        'notify_channels' => 'array',
        'notify_required' => 'boolean',
    ];

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return RequestTypeStepsFactory::new();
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

    public function requestType()
    {
        return $this->belongsTo(RequestTypesModel::class, 'request_type_id');
    }
    // approver_role_ids/approver_permission_ids/approver_user_ids are JSON id sets, not single
    // FKs, so there's no belongsTo() for them -- ApprovalResolutionService resolves the candidate
    // set per dimension directly. See RequestTypeStepsModel::COMBINATOR_* and 13's Decisions.

}
