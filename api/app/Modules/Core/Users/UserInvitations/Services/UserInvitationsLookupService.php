<?php

namespace App\Modules\Core\Users\UserInvitations\Services;

use App\Modules\Core\Users\UserInvitations\UserInvitationsModel;
use App\Modules\Kernel\Access\Auth\Services\Password\PasswordPolicy;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\Users\UsersModel;

/**
 * POST /invitations/lookup: what the Accept invitation page shows before anything is sent. A token nobody
 * issued answers only state=invalid; a real one also names the organization, who invited, and the masked contact
 * the code goes to. A used link says so, so the user is sent to sign in instead.
 */
class UserInvitationsLookupService
{
    public function execute(array $data): array
    {
        $data = validator($data, ['token' => 'required|string|max:255'])->validate();

        $invitation = UserInvitationsModel::query()->where('token_hash', hash('sha256', $data['token']))->first();
        if (! $invitation || ! $invitation->user) {
            return ['state' => 'invalid'];
        }

        $state = $invitation->consumed_at ? 'used' : ($invitation->isExpired() ? 'expired' : 'valid');
        $user = $invitation->user;
        $organization = $invitation->organization_id ? Organizations::find((int) $invitation->organization_id) : null;
        $inviter = $invitation->created_by_id && (string) $invitation->created_by_id !== (string) UsersModel::SYSTEM
            ? UsersModel::query()->whereKey($invitation->created_by_id)->value('name')
            : null;

        return [
            'state' => $state,
            'organization' => $organization?->name,
            'inviter' => $inviter,
            'name' => $user->name,
            'channel' => InvitationContact::channel($user),
            'contact' => InvitationContact::masked($user),
            // Prefills the sign-in box once the password is set.
            'sign_in_as' => $user->email ?: $user->phone ?: $user->username,
            // The password checklist on the screen asks for the same length the server checks.
            'password_min_length' => app(PasswordPolicy::class)->minLength(),
        ];
    }
}
