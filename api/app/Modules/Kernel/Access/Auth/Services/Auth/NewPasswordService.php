<?php

namespace App\Modules\Kernel\Access\Auth\Services\Auth;

use App\Modules\Kernel\Access\Auth\ForcePasswordResetModel;
use App\Modules\Kernel\Access\Auth\Services\Password\PasswordPolicy;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Platform\Services\BaseService;
use App\Platform\Support\ApplicationException;
use Illuminate\Support\Facades\Hash;

/**
 * POST /auth/new-password: sets the password with the emailed link (an administrator's reset, or "It wasn't me"). The
 * user is active again, the link is used, and every session the old password opened ends. A link that no longer works
 * is refused with its state (used, expired, invalid), as the check answers it.
 */
class NewPasswordService extends BaseService
{
    private const REFUSED = [
        'used' => 'This link was already used to set a password. Sign in with it, or ask your administrator for a new link.',
        'expired' => 'This link has expired. Ask your administrator for a new link.',
        'invalid' => 'This link does not work. Ask your administrator for a new link.',
    ];

    protected function rules(array $data, array $params): array
    {
        return [
            'token' => ['required', 'string', 'max:128'],
            'password' => ['required', 'confirmed', app(PasswordPolicy::class)->rule()],
        ];
    }

    protected function process(array $valid, array $params): array
    {
        $reset = ForcePasswordResetModel::withTrashed()->where('token_hash', hash('sha256', $valid['token']))->lockForUpdate()->first();
        $state = $reset?->state() ?? 'invalid';
        if ($state !== 'ready') {
            throw new ApplicationException(self::REFUSED[$state], ['state' => $state, 'token' => [self::REFUSED[$state]]]);
        }

        $user = $reset->user;
        $user->update([
            'password' => Hash::make($valid['password']),
            'status_id' => StatusesModel::ACTIVE,
            'password_set_at' => now(),
        ]);
        $user->tokens()->delete();
        $reset->update(['consumed_at' => now()]);

        return $this->ok(['state' => 'used'], 'Your new password is set. Sign in with it.');
    }
}
