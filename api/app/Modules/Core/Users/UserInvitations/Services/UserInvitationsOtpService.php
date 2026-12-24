<?php

namespace App\Modules\Core\Users\UserInvitations\Services;

use App\Modules\Core\Users\UserInvitations\UserInvitationsModel;
use App\Modules\Kernel\Access\Auth\OTPModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UserInvitationsOtpService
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
            'otp' => 'required|string|size:6|regex:/^\d+$/',
        ])->validate();
    }

    protected function process(array $data): array
    {
        // Find invitation by token hash
        $tokenHash = hash('sha256', $data['token']);
        $invitation = UserInvitationsModel::where('token_hash', $tokenHash)
            ->whereNull('consumed_at')
            ->first();

        if (! $invitation || $invitation->isExpired()) {
            return Helpers::error(__('auth.invitation_invalid'), 422);
        }

        // Load user
        $user = $invitation->user;

        // Find unused, unexpired OTP
        $otp = OTPModel::where('user_id', $user->id)
            ->where('type', 'invitation')
            ->where('code', $data['otp'])
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

        if (! $otp) {
            return Helpers::error(__('auth.otp_invalid'), 422);
        }

        // Mark OTP as used
        $otp->markAsUsed();

        // Generate ticket
        $rawTicket = Str::random(64);
        $ticketHash = hash('sha256', $rawTicket);

        // Update invitation with ticket
        $invitation->update([
            'ticket_hash' => $ticketHash,
            'ticket_expires_at' => now()->addMinutes(10),
        ]);

        return Helpers::success(['ticket' => $rawTicket], __('auth.otp_verified'));
    }
}
