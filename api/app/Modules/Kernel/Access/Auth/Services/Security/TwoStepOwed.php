<?php

namespace App\Modules\Kernel\Access\Auth\Services\Security;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Whether a user still owes the organization an authenticator app before working in it: the organization requires
 * two-step verification, they signed in with a password, and they have not set up the app. A sign-in method such as
 * Google is both steps already, so its session never owes it.
 */
class TwoStepOwed
{
    /** The ability a session gets when a sign-in method, not a password, signed it in. */
    public const BY_METHOD = 'signed-in-with-method';

    public function for(UsersModel $user, mixed $token = null): bool
    {
        if (CurrentOrganization::instance()->get() === null || ! (bool) SettingsModel::getSetting('require_2fa', false)) {
            return false;
        }
        if ($user->hasTwoFactor()) {
            return false;
        }

        return ! ($token instanceof PersonalAccessToken && in_array(self::BY_METHOD, (array) $token->abilities, true));
    }
}
