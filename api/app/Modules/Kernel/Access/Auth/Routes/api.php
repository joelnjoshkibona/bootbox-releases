<?php

use App\Modules\Kernel\Access\Auth\AccountSecurityController;
use App\Modules\Kernel\Access\Auth\AuthController;
use App\Modules\Kernel\Access\Auth\SignInMethodsController;
use Illuminate\Support\Facades\Route;

// Auth Routes
Route::prefix('auth')->group(function () {

    // Auth routes with rate limiting
    Route::middleware('throttle:auth')->group(function () {
        Route::post('login', [AuthController::class, 'login']);
        Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
        Route::post('reset-password', [AuthController::class, 'resetPassword']);

        // a sign-in method's one-time code, swapped for a session: counted like a sign-in
        Route::post('{method}/exchange', [SignInMethodsController::class, 'exchange'])->where('method', '[a-z][a-z0-9-]*');
    });

    // sign-in methods besides a password (Google): what is on, and the round trip through the provider (a state used once)
    Route::middleware('throttle:30,1')->group(function () {
        Route::get('methods', [SignInMethodsController::class, 'methods']);
        Route::get('{method}', [SignInMethodsController::class, 'show'])->where('method', '[a-z][a-z0-9-]*');
        Route::get('{method}/redirect', [SignInMethodsController::class, 'redirect'])->where('method', '[a-z][a-z0-9-]*');
        Route::get('{method}/callback', [SignInMethodsController::class, 'callback'])->where('method', '[a-z][a-z0-9-]*');
    });

    // OTP routes with rate limiting
    // The sign-in email's links (no sign-in): what the sign-in was, then the action the user confirmed. The page makes
    // both calls, so it gets more than the OTP limit; a link's token is 64 random characters, not something to guess.
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('sign-in-alert', [AccountSecurityController::class, 'signInAlert']);
        Route::post('sign-in-alert/act', [AccountSecurityController::class, 'actOnSignInAlert']);
    });

    Route::middleware('throttle:otp')->group(function () {
        Route::post('otp/resend', [AuthController::class, 'resendOtp']);
        Route::post('otp/confirm', [AuthController::class, 'confirmOtp']);
    });

    // The emailed link to set a new password (an administrator's reset, or "It wasn't me"): whether it still works,
    // then the password. The page makes both calls; a link's token is 64 random characters, not something to guess.
    Route::middleware('throttle:10,1')->group(function () {
        Route::get('new-password/check', [AuthController::class, 'checkNewPassword']);
        Route::post('new-password', [AuthController::class, 'setNewPassword']);
    });

});

// Protected Auth + Profile Routes
Route::middleware('auth:sanctum')->group(function () {
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::get('profile', [AuthController::class, 'profile']);
    Route::get('profile/locations', [AuthController::class, 'locations']);
    Route::put('profile/update', [AuthController::class, 'updateProfile']);
    Route::put('profile/language', [AuthController::class, 'updateLanguage']);
    Route::put('profile/password', [AuthController::class, 'changePassword']);

    // The user's own sign-in details: a new email or phone is confirmed with a code sent to it; a username needs the password.
    Route::post('profile/contact', [AccountSecurityController::class, 'startContactChange']);
    Route::post('profile/contact/confirm', [AccountSecurityController::class, 'confirmContactChange']);
    Route::put('profile/username', [AccountSecurityController::class, 'changeUsername']);

    // The user's own sign-in security: an authenticator app, its recovery codes, and the devices that skip the second step.
    Route::post('profile/two-factor', [AccountSecurityController::class, 'startTwoFactor']);
    Route::post('profile/two-factor/confirm', [AccountSecurityController::class, 'confirmTwoFactor']);
    Route::post('profile/two-factor/recovery-codes', [AccountSecurityController::class, 'recoveryCodes']);
    Route::post('profile/two-factor/disable', [AccountSecurityController::class, 'disableTwoFactor']);
    Route::get('profile/trusted-devices', [AccountSecurityController::class, 'trustedDevices']);
    Route::delete('profile/trusted-devices/{id}', [AccountSecurityController::class, 'forgetDevice'])->whereNumber('id');
    Route::delete('profile/trusted-devices', [AccountSecurityController::class, 'forgetAllDevices']);
});
