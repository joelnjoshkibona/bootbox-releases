<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations;

use App\Modules\Core\Approvals\RequestApprovals\RequestApprovalsModel;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ApprovalDelegationsModel extends BaseModel
{
    use BelongsToOrganization, HasFactory, SoftDeletes;

    public const MODULE = 'ApprovalDelegations';

    public const TABLE = 'approval_delegations';

    protected $table = self::TABLE;

    /** asked of the delegate; counts only once accepted. */
    public const STATUS_REQUESTED = 'requested';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_DECLINED = 'declined';

    public const STATUS_ENDED = 'ended';

    /** Made before delegations needed consent: made without asking; counts as accepted. */
    public const STATUS_ACTIVE = 'active';

    /** Made before delegations needed consent: reads as ended. */
    public const STATUS_REVOKED = 'revoked';

    public const STATUS_EXPIRED = 'expired';

    /** The statuses that count (inside the dates, while the source holds). */
    public const COUNTING = [self::STATUS_ACCEPTED, self::STATUS_ACTIVE];

    protected $primaryKey = 'id';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $casts = [
        'valid_from' => 'date:Y-m-d',
        'valid_to' => 'date:Y-m-d',
        'acting_as' => 'boolean',
        'answered_at' => 'datetime',
    ];

    /**
     * reversing the action that opened it (withdrawing a leave's approval) removes it even after the delegate
     * answered: the answer is its own lifecycle, not someone's change to keep.
     */
    public function undoOverItsChanges(): bool
    {
        return true;
    }

    /** what opened it (a leave), if a module did. */
    public function source(): MorphTo
    {
        return $this->morphTo('source', 'source_type', 'source_id');
    }

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return ApprovalDelegationsFactory::new();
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

    public function delegatorUser()
    {
        return $this->belongsTo(UsersModel::class, 'delegator_user_id');
    }

    public function delegateUser()
    {
        return $this->belongsTo(UsersModel::class, 'delegate_user_id');
    }

    /** The request types it covers; none = every type. */
    public function requestTypes()
    {
        return $this->belongsToMany(RequestTypesModel::class, 'approval_delegation_request_types', 'approval_delegation_id', 'request_type_id');
    }

    public function requestApprovals()
    {
        return $this->hasMany(RequestApprovalsModel::class, 'approval_delegation_id');
    }
}
