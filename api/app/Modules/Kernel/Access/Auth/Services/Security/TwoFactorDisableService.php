<?php

namespace App\Modules\Kernel\Access\Auth\Services\Security;

use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\BaseService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Turns the authenticator app off, after the password is asked again. Sign-in goes back to asking for a code sent by
 * email: there is always a second step. Refused while the organization requires the app of every user.
 */
class TwoFactorDisableService extends BaseService
{
    use ChecksPassword;

    protected function rules(array $data, array $params): array
    {
        return ['password' => ['required', 'string']];
    }

    protected function process(array $valid, array $params): array
    {
        /** @var UsersModel $user */
        $user = Auth::user();
        $this->checkPassword($user, $valid['password']);
        if ((bool) SettingsModel::getSetting('require_2fa', false)) {
            throw ValidationException::withMessages(['two_factor' => [__('Your organization requires an authenticator app, so it stays on. An Owner or Admin can change this in Settings.')]]);
        }
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();

        return $this->ok(null, 'The authenticator app is off; sign-in will ask for a code sent by email.');
    }
}
