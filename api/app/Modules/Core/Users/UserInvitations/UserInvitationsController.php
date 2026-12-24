<?php

namespace App\Modules\Core\Users\UserInvitations;

use App\Http\Controllers\Controller;
use App\Modules\Core\Users\UserInvitations\Services\UserInvitationsLookupService;
use App\Modules\Core\Users\UserInvitations\Services\UserInvitationsOtpService;
use App\Modules\Core\Users\UserInvitations\Services\UserInvitationsResendOtpService;
use App\Modules\Core\Users\UserInvitations\Services\UserInvitationsSetPasswordService;
use App\Modules\Core\Users\UserInvitations\Services\UserInvitationsVerifyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserInvitationsController extends Controller
{
    /**
     * What the Accept invitation page shows.
     * POST /api/invitations/lookup
     */
    public function lookup(Request $request): JsonResponse
    {
        return response()->json(['data' => app(UserInvitationsLookupService::class)->execute($request->all())]);
    }

    /**
     * Verify invitation token and send OTP.
     * POST /api/invitations/verify
     */
    public function verify(Request $request): JsonResponse
    {
        $result = app(UserInvitationsVerifyService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /**
     * Verify OTP and generate ticket.
     * POST /api/invitations/otp
     */
    public function otp(Request $request): JsonResponse
    {
        $result = app(UserInvitationsOtpService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /**
     * Resend OTP.
     * POST /api/invitations/resend-otp
     */
    public function resendOtp(Request $request): JsonResponse
    {
        $result = app(UserInvitationsResendOtpService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /**
     * Set password with ticket and complete invitation.
     * POST /api/invitations/set-password
     */
    public function setPassword(Request $request): JsonResponse
    {
        $result = app(UserInvitationsSetPasswordService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }
}
