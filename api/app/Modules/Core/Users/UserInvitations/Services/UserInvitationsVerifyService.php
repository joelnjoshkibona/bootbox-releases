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

class UserInvitationsVerifyService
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
            'identifier' => 'nullable|string',
        ])->validate();
    }

    protected function process(array $data): array
    {
        // Hash the token
        $tokenHash = hash('sha256', $data['token']);

        // Find invitation
        $invitation = UserInvitationsModel::where('token_hash', $tokenHash)
            ->whereNull('consumed_at')
            ->first();

        if (! $invitation || $invitation->isExpired()) {
            return Helpers::error(__('auth.invitation_invalid'), 422);
        }

        // Load user
        $user = $invitation->user;

        // the identifier is optional (the Accept invitation page sends none: a phone invitee never saw their
        // username); when it is sent it must still match.
        $identifier = $data['identifier'] ?? null;
        if ($identifier !== null && $identifier !== '' && $user->email !== $identifier && $user->username !== $identifier) {
            return Helpers::error(__('auth.invitation_invalid'), 422);
        }

        // no channel can carry a code (a phone invite without an SMS sender, whose link the admin handed over in
        // user): the link is the proof, so the ticket is issued at once.
        $channel = InvitationContact::channel($user);
        if ($channel === InvitationContact::NONE) {
            $rawTicket = Str::random(64);
            $invitation->update(['ticket_hash' => hash('sha256', $rawTicket), 'ticket_expires_at' => now()->addMinutes(10)]);

            return Helpers::success(['channel' => $channel, 'ticket' => $rawTicket], __('auth.otp_verified'));
        }

        // Generate OTP code
        $otp_code = sprintf('%06d', FixedOtp::code());

        // Store OTP in otps table
        OTPModel::create([
            'id' => Str::uuid(),
            'user_id' => $user->id,
            'code' => $otp_code,
            'type' => 'invitation',
            'channel' => $channel,
            'expires_at' => now()->addMinutes(5),
        ]);

        // Dispatch OTP notification
        try {
            app(NotificationDispatchService::class)->dispatch($user->id, 'auth.otp_sent', [
                'code' => $otp_code,
                'action_type' => 'Account Activation',
                'user_name' => $user->name,
                'app_name' => config('app.name'),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to send OTP for user #'.$user->id.': '.$e->getMessage());
        }

        return Helpers::success(['channel' => $channel, 'contact' => InvitationContact::masked($user)], __('auth.otp_sent'));
    }
}
