<?php

namespace App\Modules\Kernel\Access\Auth;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Access\Auth\Services\Profile\ContactChangeConfirmService;
use App\Modules\Kernel\Access\Auth\Services\Profile\ContactChangeStartService;
use App\Modules\Kernel\Access\Auth\Services\Profile\UsernameChangeService;
use App\Modules\Kernel\Access\Auth\Services\Security\SignInAlertActService;
use App\Modules\Kernel\Access\Auth\Services\Security\SignInAlertLookupService;
use App\Modules\Kernel\Access\Auth\Services\Security\TrustedDevicesForgetService;
use App\Modules\Kernel\Access\Auth\Services\Security\TrustedDevicesService;
use App\Modules\Kernel\Access\Auth\Services\Security\TwoFactorConfirmService;
use App\Modules\Kernel\Access\Auth\Services\Security\TwoFactorDisableService;
use App\Modules\Kernel\Access\Auth\Services\Security\TwoFactorRecoveryCodesService;
use App\Modules\Kernel\Access\Auth\Services\Security\TwoFactorStartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The signed-in user's own sign-in details and security (their email, phone and username; an authenticator app; trusted
 * devices), and the sign-in email's links.
 */
class AccountSecurityController extends Controller
{
    private function answer(array $result): JsonResponse
    {
        return response()->json($result, $result['code'] ?? 200);
    }

    public function startContactChange(Request $request): JsonResponse
    {
        return $this->answer(app(ContactChangeStartService::class)->execute($request->only('field', 'value', 'password')));
    }

    public function confirmContactChange(Request $request): JsonResponse
    {
        return $this->answer(app(ContactChangeConfirmService::class)->execute($request->only('code')));
    }

    public function changeUsername(Request $request): JsonResponse
    {
        return $this->answer(app(UsernameChangeService::class)->execute($request->only('username', 'password')));
    }

    public function startTwoFactor(): JsonResponse
    {
        return $this->answer(app(TwoFactorStartService::class)->execute([]));
    }

    public function confirmTwoFactor(Request $request): JsonResponse
    {
        return $this->answer(app(TwoFactorConfirmService::class)->execute($request->only('code')));
    }

    public function recoveryCodes(Request $request): JsonResponse
    {
        return $this->answer(app(TwoFactorRecoveryCodesService::class)->execute($request->only('password')));
    }

    public function disableTwoFactor(Request $request): JsonResponse
    {
        return $this->answer(app(TwoFactorDisableService::class)->execute($request->only('password')));
    }

    public function trustedDevices(): JsonResponse
    {
        return $this->answer(app(TrustedDevicesService::class)->execute([]));
    }

    public function forgetDevice(int $id): JsonResponse
    {
        return $this->answer(app(TrustedDevicesForgetService::class)->execute([], ['id' => $id]));
    }

    public function forgetAllDevices(): JsonResponse
    {
        return $this->answer(app(TrustedDevicesForgetService::class)->execute([]));
    }

    public function signInAlert(Request $request): JsonResponse
    {
        return $this->answer(app(SignInAlertLookupService::class)->execute($request->only('token')));
    }

    public function actOnSignInAlert(Request $request): JsonResponse
    {
        return $this->answer(app(SignInAlertActService::class)->execute($request->only('token', 'action')));
    }
}
