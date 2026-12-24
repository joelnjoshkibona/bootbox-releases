<?php

namespace App\Modules\Kernel\Access\Auth;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Access\Auth\Services\Auth\ConfirmOtpService;
use App\Modules\Kernel\Access\Auth\Services\Auth\ForgotPasswordService;
use App\Modules\Kernel\Access\Auth\Services\Auth\LoginService;
use App\Modules\Kernel\Access\Auth\Services\Auth\NewPasswordCheckService;
use App\Modules\Kernel\Access\Auth\Services\Auth\NewPasswordService;
use App\Modules\Kernel\Access\Auth\Services\Auth\ResendOtpService;
use App\Modules\Kernel\Access\Auth\Services\Auth\ResetPasswordService;
use App\Modules\Kernel\Access\Auth\Services\Profile\AccessibleLocationsService;
use App\Modules\Kernel\Access\Auth\Services\Profile\ChangePasswordService;
use App\Modules\Kernel\Access\Auth\Services\Profile\UpdateProfileLanguageService;
use App\Modules\Kernel\Access\Auth\Services\Profile\UpdateProfileService;
use App\Modules\Kernel\Access\Auth\Services\Profile\ViewProfileService;
use App\Platform\Support\Helpers;
use App\Platform\Support\Languages;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        $result = app(LoginService::class)->execute($request->all());

        return response()->json(Helpers::success(
            $result,
            'OTP sent successfully'
        ));
    }

    public function resendOtp(Request $request)
    {
        $result = app(ResendOtpService::class)->execute($request->all());

        return response()->json(Helpers::success(
            $result,
            'OTP resent successfully'
        ));
    }

    public function confirmOtp(Request $request)
    {
        $result = app(ConfirmOtpService::class)->execute($request->all());

        return response()->json(Helpers::success(
            $result,
            __('auth.login_successful')
        ));
    }

    public function forgotPassword(Request $request)
    {
        $result = app(ForgotPasswordService::class)->execute($request->all());

        return response()->json(Helpers::success(
            $result,
            __('auth.password_reset_otp_sent')
        ));
    }

    public function resetPassword(Request $request)
    {
        $result = app(ResetPasswordService::class)->execute($request->all());

        return response()->json(Helpers::success(
            $result,
            __('auth.password_reset')
        ));
    }

    public function profile(Request $request)
    {
        $result = app(ViewProfileService::class)->execute(['location_id' => $request->query('location_id')]);

        return response()->json(Helpers::success(
            $result,
            __('auth.profile_retrieved')
        ));
    }

    public function locations()
    {
        return response()->json(Helpers::success(
            app(AccessibleLocationsService::class)->execute(),
            __('auth.profile_retrieved')
        ));
    }

    /** PUT /profile/language: the language the user chose, or null for none. */
    public function updateLanguage(Request $request)
    {
        $result = app(UpdateProfileLanguageService::class)->execute($request->all());
        app()->setLocale(Languages::pick($result['language'] ?? app()->getLocale())); // answered in the language just chosen

        return response()->json(Helpers::success($result, __('auth.profile_updated')));
    }

    public function updateProfile(Request $request)
    {
        $result = app(UpdateProfileService::class)->execute($request->all());

        return response()->json(Helpers::success(
            $result,
            __('auth.profile_updated')
        ));
    }

    public function changePassword(Request $request)
    {
        $result = app(ChangePasswordService::class)->execute($request->all());

        return response()->json(Helpers::success(
            $result,
            __('auth.password_changed')
        ));
    }

    /** GET /auth/new-password/check?token=: whether the emailed new-password link still works. */
    public function checkNewPassword(Request $request)
    {
        $result = app(NewPasswordCheckService::class)->execute($request->only('token'));

        return response()->json($result, $result['code'] ?? 200);
    }

    /** POST /auth/new-password: sets the password with that link. */
    public function setNewPassword(Request $request)
    {
        $result = app(NewPasswordService::class)->execute($request->only('token', 'password', 'password_confirmation'));

        return response()->json($result, $result['code'] ?? 200);
    }

    public function logout(Request $request)
    {
        // Revoke the Sanctum API token for token-authenticated clients (the phone app, API).
        $token = $request->user()?->currentAccessToken();
        if ($token && method_exists($token, 'delete')) {
            $token->delete();
        }

        // Invalidate the session for browser SPA clients.
        Auth::guard('web')->logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(Helpers::success(null, __('auth.logout')));
    }
}
