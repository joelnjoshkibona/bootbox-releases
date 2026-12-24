<?php

namespace App\Modules\Core\Access\ApiKeys;

use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Sanctum\PersonalAccessToken;

/** a user's key in one organization. Its secret is its Sanctum token's (a hash only); its scopes are the token's abilities. */
class ApiKeysModel extends Model
{
    use BelongsToOrganization;

    public const TABLE = 'api_keys';

    protected $table = self::TABLE;

    protected $guarded = [];

    protected $hidden = ['token_id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(UsersModel::class, 'user_id');
    }

    public function token(): BelongsTo
    {
        return $this->belongsTo(PersonalAccessToken::class, 'token_id');
    }

    /** The key as the page shows it: never its secret. */
    public function present(): array
    {
        $token = $this->token;
        $expires = $token?->expires_at;

        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'prefix' => $this->prefix,
            'scopes' => array_values((array) ($token?->abilities ?? [])),
            'rate_limit' => (int) $this->rate_limit,
            'last_used_at' => $token?->last_used_at?->toIso8601String(),
            'expires_at' => $expires?->toIso8601String(),
            'status' => $expires !== null && $expires->isPast() ? 'expired' : 'active',
            'user' => $this->user ? ['uuid' => $this->user->uuid, 'name' => $this->user->name] : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
