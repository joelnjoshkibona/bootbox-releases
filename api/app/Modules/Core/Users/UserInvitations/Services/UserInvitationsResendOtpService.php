<?php

namespace App\Modules\Core\Users\UserInvitations\Services;

use App\Modules\Core\Users\UserInvitations\UserInvitationsModel;
use App\Modules\Kernel\Access\Auth\FixedOtp;
use App\Modules\Kernel\Access\Auth\OTPModel;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationDispatchService;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class UserInvitationsResendOtpService
{
    public function execute(array $data): array
    {
        DB::beginTransaction();
        try {
            $validData = $this->validateData($data);
            $result = $this->process($validData);
            DB::commit();

            return $result;
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    protected function validateData(array $data): array
    {
        return validator($data, [
            'token' => 'required|string',
        ])->validate();
    }

    protected function process(array $data): array
    {
        // Find invitation
        $tokenHash = hash('sha256', $data['token']);
        $invitation = UserInvitationsModel::where('token_hash', $tokenHash)
            ->whereNull('consumed_at')
            ->first();

        if (! $invitation || $invitation->isExpired()) {
            return Helpers::error(__('auth.invitation_invalid'), 422);
        }

        // nothing to resend when no channel can carry a code.
        $channel = InvitationContact::channel($invitation->user);
        if ($channel === InvitationContact::NONE) {
            return Helpers::error(__('auth.invitation_invalid'), 422);
        }

        // Rate limit check: if last OTP created <60s ago, reject
        $lastOtp = OTPModel::where('user_id', $invitation->user_id)
            ->where('type', 'invitation')
            ->latest('created_at')
            ->first();

        if ($lastOtp && $lastOtp->created_at->diffInSeconds(now()) < 60) {
            return Helpers::error(__('auth.rate_limited'), 429);
        }

        // Generate new OTP
        $otp_code = sprintf('%06d', FixedOtp::code());

        // Store OTP
        OTPModel::create([
            'id' => Str::uuid(),
            'user_id' => $invitation->user_id,
            'code' => $otp_code,
            'type' => 'invitation',
            'channel' => $channel,
            'expires_at' => now()->addMinutes(5),
        ]);

        // Dispatch OTP notification
        try {
            app(NotificationDispatchService::class)->dispatch($invitation->user_id, 'auth.otp_sent', [
                'code' => $otp_code,
                'action_type' => 'Account Activation',
                'user_name' => $invitation->user->name,
                'app_name' => config('app.name'),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to send OTP for user #'.$invitation->user_id.': '.$e->getMessage());
        }

        return Helpers::success(null, __('auth.otp_resent'));
    }
}
