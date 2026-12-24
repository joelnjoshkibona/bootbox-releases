<?php

namespace App\Modules\Core\Approvals\RequestApprovals;

use App\Modules\Core\Approvals\ApprovalDelegations\ApprovalDelegationsModel;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class RequestApprovalsModel extends BaseModel
{
    use HasFactory, SoftDeletes;

    public const MODULE = 'RequestApprovals';

    public const TABLE = 'request_approvals';

    protected $table = self::TABLE;

    public const DECISION_PENDING = 'pending';

    public const DECISION_APPROVED = 'approved';

    public const DECISION_REJECTED = 'rejected';

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $casts = [
        'step_no' => 'integer',
        'acted_at' => 'datetime',
        'is_owner_override' => 'boolean',
    ];

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return RequestApprovalsFactory::new();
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

    public function request()
    {
        return $this->belongsTo(RequestsModel::class, 'request_id');
    }

    public function approverUser()
    {
        return $this->belongsTo(UsersModel::class, 'approver_user_id');
    }

    public function actedByUser()
    {
        return $this->belongsTo(UsersModel::class, 'acted_by_user_id');
    }

    public function approvalDelegation()
    {
        return $this->belongsTo(ApprovalDelegationsModel::class, 'approval_delegation_id');
    }
}
