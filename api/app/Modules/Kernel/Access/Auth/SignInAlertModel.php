<?php

namespace App\Modules\Kernel\Access\Auth;

use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A sign-in the user was emailed about, and what its links may undo; only the sha256 of the links' token is stored. */
class SignInAlertModel extends BaseModel
{
    public const MODULE = 'Auth';

    public const TABLE = 'sign_in_alerts';

    /** How long the email's links work. */
    public const LIFETIME_DAYS = 7;

    /** The email's two links: end that sign-in, or treat the account as taken. */
    public const SIGN_OUT = 'sign_out';

    public const NOT_ME = 'not_me';

    protected $table = self::TABLE;

    protected $casts = [
        'trusted' => 'boolean',
        'signed_in_at' => 'datetime',
        'acted_at' => 'datetime',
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
