<?php

namespace App\Modules\Kernel\Access\Auth\Services\Security;

use App\Modules\Kernel\Access\Auth\Services\TwoFactor\TwoFactorService;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\BaseService;
use App\Platform\Support\ApplicationException;
use Illuminate\Support\Facades\Auth;

/** New recovery codes for the authenticator app, replacing the old ones; the password is asked again first. */
class TwoFactorRecoveryCodesService extends BaseService
{
    use ChecksPassword;

    public function __construct(private TwoFactorService $twoFactor) {}

    protected function rules(array $data, array $params): array
    {
        return ['password' => ['required', 'string']];
    }

    protected function process(array $valid, array $params): array
    {
        /** @var UsersModel $user */
        $user = Auth::user();
        $this->checkPassword($user, $valid['password']);
        if (! $user->hasTwoFactor()) {
            throw new ApplicationException(__('Set up an authenticator app first.'));
        }

        $codes = $this->twoFactor->newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();

        return $this->ok(['recovery_codes' => $codes], 'New recovery codes made; the old ones no longer work.');
    }
}
