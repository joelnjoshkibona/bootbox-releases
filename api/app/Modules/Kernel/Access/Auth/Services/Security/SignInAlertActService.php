<?php

namespace App\Modules\Kernel\Access\Auth\Services\Security;

use App\Modules\Kernel\Access\Auth\SignInAlertModel;
use App\Modules\Kernel\Access\Auth\TrustedDeviceModel;
use App\Modules\Kernel\Users\Users\Services\UsersForceResetPasswordService;
use App\Platform\Services\BaseService;
use App\Platform\Support\ApplicationException;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Acts on a sign-in email's link, once, after the user confirmed on the page it opened.
 *
 * - sign_out: that sign-in's session ends and the device it used or was trusted as is forgotten.
 * - not_me: every session ends, every trusted device is forgotten, and the account waits for a new password: the user
 *   is emailed a link to set one, as when an administrator forces a reset.
 */
class SignInAlertActService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return [
            'token' => ['required', 'string', 'max:128'],
            'action' => ['required', Rule::in([SignInAlertModel::SIGN_OUT, SignInAlertModel::NOT_ME])],
        ];
    }

    protected function process(array $valid, array $params): array
    {
        $alert = SignInAlertModel::query()->where('token_hash', SignInAlertModel::hash($valid['token']))->lockForUpdate()->first();
        if (! $alert || $alert->acted_at || $alert->expires_at->isPast()) {
            throw new ApplicationException(__('This link no longer works. Sign in and look at your trusted devices, or change your password.'));
        }
        $user = $alert->user;

        if ($valid['action'] === SignInAlertModel::SIGN_OUT) {
            if ($alert->access_token_id) {
                PersonalAccessToken::query()->whereKey($alert->access_token_id)->where('tokenable_id', $user->id)->delete();
            }
            if ($alert->trusted_device_id) {
                TrustedDeviceModel::query()->whereKey($alert->trusted_device_id)->where('user_id', $user->id)->delete();
            }
        } else {
            $user->tokens()->delete();
            TrustedDeviceModel::query()->where('user_id', $user->id)->delete();
            app(UsersForceResetPasswordService::class)->execute(['uuid' => $user->uuid, 'reason' => 'not_me']);
        }

        $alert->update(['action' => $valid['action'], 'acted_at' => now()]);

        return $this->ok(['action' => $valid['action']], $valid['action'] === SignInAlertModel::SIGN_OUT
            ? 'That device is signed out.'
            : 'Every device is signed out. Check your email for a link to set a new password.');
    }
}
