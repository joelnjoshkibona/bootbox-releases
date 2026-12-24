<?php

namespace App\Modules\Core\Users\UserInvitations;

use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class UserInvitationsModel extends BaseModel
{
    use HasFactory, SoftDeletes;

    public const MODULE = 'UserInvitations';

    public const TABLE = 'user_invitations';

    protected $table = self::TABLE;

    protected $keyType = 'string';

    public $incrementing = false;

    protected $casts = [
        'ticket_expires_at' => 'datetime',
        'consumed_at' => 'datetime',
        'expires_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return UserInvitationsFactory::new();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(
            UsersModel::class,
            'user_id',
            'id'
        );
    }

    public function isExpired(): bool
    {
        return $this->expires_at && now()->greaterThan($this->expires_at);
    }

    public function isConsumed(): bool
    {
        return $this->consumed_at !== null;
    }

    public function isTicketValid(): bool
    {
        return $this->ticket_hash && $this->ticket_expires_at && now()->lessThan($this->ticket_expires_at);
    }
}
