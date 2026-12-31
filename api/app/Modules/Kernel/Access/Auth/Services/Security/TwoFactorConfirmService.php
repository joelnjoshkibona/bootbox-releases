<?php

namespace App\Modules\Kernel\Access\Auth\Services\Security;

use App\Modules\Kernel\Access\Auth\Services\TwoFactor\TwoFactorService;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\BaseService;
use App\Platform\Support\ApplicationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * Finishes setting up an authenticator app with its first code. From then on sign-in asks for the app's code instead of
 * an emailed one. Returns the recovery codes, which are shown once.
 */
class TwoFactorConfirmService extends BaseService
{
    public function __construct(private TwoFactorService $twoFactor) {}

    protected function rules(array $data, array $params): array
    {
        return ['code' => ['required', 'string']];
    }

    protected function process(array $valid, array $params): array
    {
        /** @var UsersModel $user */
        $user = Auth::user();
        if ($user->hasTwoFactor()) {
            throw new ApplicationException(__('An authenticator app is already set up.'));
        }
        if ($user->two_factor_secret === null) {
            throw new ApplicationException(__('Start setting up the app first.'));
        }
        if (! $this->twoFactor->verifyPending($user, trim($valid['code']))) {
            throw ValidationException::withMessages(['code' => [__('That code is not right. Type the 6 digits your app shows now.')]]);
        }

        $codes = $this->twoFactor->newRecoveryCodes();
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => $codes])->save();

        return $this->ok(['recovery_codes' => $codes], 'Two-step verification with an app is on.');
    }
}
