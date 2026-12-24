<?php

use App\Modules\Core\Users\UserInvitations\UserInvitationsController;
use Illuminate\Support\Facades\Route;

// Public invitation routes (no auth required); throttled per IP since they take a token from the open internet.
Route::middleware('throttle:30,1,invitations')->group(function () {
    Route::post('/invitations/lookup', [UserInvitationsController::class, 'lookup']);
    Route::post('/invitations/verify', [UserInvitationsController::class, 'verify']);
    Route::post('/invitations/otp', [UserInvitationsController::class, 'otp']);
    Route::post('/invitations/resend-otp', [UserInvitationsController::class, 'resendOtp']);
    Route::post('/invitations/set-password', [UserInvitationsController::class, 'setPassword']);
});
