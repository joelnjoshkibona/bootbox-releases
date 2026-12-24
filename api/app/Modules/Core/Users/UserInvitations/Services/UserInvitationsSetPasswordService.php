<?php

namespace App\Modules\Core\Users\UserInvitations\Services;

use App\Modules\Core\Users\UserInvitations\UserInvitationsModel;
use App\Modules\Kernel\Access\Auth\Services\Password\PasswordPolicy;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserInvitationsSetPasswordService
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
            'ticket' => 'required|string',
            'password' => ['required', 'confirmed', app(PasswordPolicy::class)->rule()],
            'password_confirmation' => 'required|string',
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

        // Validate ticket
        $ticketHash = hash('sha256', $data['ticket']);
        if ($invitation->ticket_hash !== $ticketHash || ! $invitation->isTicketValid()) {
            return Helpers::error(__('auth.ticket_invalid'), 422);
        }

        // Load user
        $user = $invitation->user;

        // active, the invitation used and the user's other open ones gone; and the password set
        AcceptInvitation::complete($user, $invitation, ['password' => Hash::make($data['password']), 'password_set_at' => now()]);

        return Helpers::success(null, __('auth.password_set'));
    }
}
