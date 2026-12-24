<?php

namespace App\Modules\Core\Users\UserInvitations;

use App\Modules\Core\Users\UserInvitations\Services\AcceptInvitation;
use App\Modules\Core\Users\UserInvitations\Services\UserInvitationsCreateService;
use App\Modules\Kernel\Users\Users\Contracts\Invitations;
use App\Modules\Kernel\Users\Users\UsersModel;

/** A new member gets an invitation by email or SMS, and joins by accepting it. */
final class UserInvitationsSender implements Invitations
{
    public function sends(): bool
    {
        return true;
    }

    public function send(int $userId): array
    {
        return app(UserInvitationsCreateService::class)->execute($userId);
    }

    public function acceptOnSignIn(UsersModel $user): bool
    {
        $invitation = AcceptInvitation::open($user);
        if ($invitation === null) {
            return false;
        }
        AcceptInvitation::complete($user, $invitation);

        return true;
    }
}
