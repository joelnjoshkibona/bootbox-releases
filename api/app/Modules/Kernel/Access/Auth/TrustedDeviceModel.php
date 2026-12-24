<?php

namespace App\Modules\Kernel\Access\Auth;

use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** a browser the user chose to remember for 30 days; only the sha256 of its token is stored. */
class TrustedDeviceModel extends BaseModel
{
    public const MODULE = 'Auth';

    public const TABLE = 'user_trusted_devices';

    public const LIFETIME_DAYS = 30;

    protected $table = self::TABLE;

    protected $casts = [
        'last_used_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(UsersModel::class, 'user_id');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
