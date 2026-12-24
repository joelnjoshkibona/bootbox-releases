<?php

namespace App\Modules\Core\Users\UserInvitations\Services;

use App\Modules\Core\Users\UserInvitations\UserInvitationsModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\Users\UsersModel;

/**
 * What accepting an invitation does, by setting a password or by signing in with a method that proves the email
 * (Google): the user becomes active, the invitation is used, and their other open invitations go.
 */
class AcceptInvitation
{
    /** The user's open invitation that has not expired, if any. */
    public static function open(UsersModel $user): ?UserInvitationsModel
    {
        $invitation = UserInvitationsModel::query()->where('user_id', $user->id)->whereNull('consumed_at')->latest('id')->first();

        return $invitation && ! $invitation->isExpired() ? $invitation : null;
    }

    /** @param  array<string, mixed>  $changes  more of the user's columns to set (a password) */
    public static function complete(UsersModel $user, UserInvitationsModel $invitation, array $changes = []): void
    {
        $user->update(['status_id' => StatusesModel::ACTIVE] + $changes);
        $invitation->update(['consumed_at' => now()]);
        UserInvitationsModel::query()->where('user_id', $user->id)->whereKeyNot($invitation->id)->whereNull('consumed_at')->update(['deleted_at' => now()]);
    }
}
