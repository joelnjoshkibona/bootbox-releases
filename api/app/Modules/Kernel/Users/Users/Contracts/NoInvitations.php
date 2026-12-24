<?php

namespace App\Modules\Kernel\Users\Users\Contracts;

use App\Modules\Kernel\Users\Users\UsersModel;

/** Nothing is sent: the platform's own answer while no feature invites. */
final class NoInvitations implements Invitations
{
    public function sends(): bool
    {
        return false;
    }

    public function send(int $userId): array
    {
        return ['status' => true, 'data' => []];
    }

    public function acceptOnSignIn(UsersModel $user): bool
    {
        return false;
    }
}
