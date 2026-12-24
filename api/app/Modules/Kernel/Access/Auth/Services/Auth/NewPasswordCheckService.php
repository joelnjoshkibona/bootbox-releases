<?php

namespace App\Modules\Kernel\Access\Auth\Services\Auth;

use App\Modules\Kernel\Access\Auth\ForcePasswordResetModel;
use App\Modules\Kernel\Access\Auth\Services\Password\PasswordPolicy;
use App\Platform\Services\BaseService;

/**
 * GET /auth/new-password/check: what the New password page shows before anything is sent, for the link an
 * administrator's reset or "It wasn't me" emailed. It says whether the link still works (ready, used, expired,
 * invalid) and the length the password rule asks for, never whose account it is.
 */
class NewPasswordCheckService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return ['token' => ['required', 'string', 'max:128']];
    }

    protected function process(array $valid, array $params): array
    {
        return $this->ok([
            'state' => ForcePasswordResetModel::forToken($valid['token'])?->state() ?? 'invalid',
            'password_min_length' => app(PasswordPolicy::class)->minLength(),
        ]);
    }
}
