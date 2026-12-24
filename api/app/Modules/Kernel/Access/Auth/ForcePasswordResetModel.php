<?php

namespace App\Modules\Kernel\Access\Auth;

use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ForcePasswordResetModel extends BaseModel
{
    use SoftDeletes;

    public const TABLE = 'force_password_resets';

    protected $table = self::TABLE;

    protected $keyType = 'string';

    public $incrementing = false;

    protected $casts = [
        'consumed_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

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

    /** The link with this token, replaced ones included; null for a token nobody issued. */
    public static function forToken(string $token): ?self
    {
        return self::withTrashed()->where('token_hash', hash('sha256', $token))->first();
    }

    /**
     * What the link can still do: ready (set a password with it), used (a password was set with it), expired (older
     * than 7 days), or invalid (a newer link replaced it, or its user is gone).
     */
    public function state(): string
    {
        return match (true) {
            $this->consumed_at !== null => 'used',
            $this->trashed() || ! $this->user => 'invalid',
            $this->isExpired() => 'expired',
            default => 'ready',
        };
    }
}
