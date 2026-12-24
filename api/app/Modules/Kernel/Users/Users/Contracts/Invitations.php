<?php

namespace App\Modules\Kernel\Users\Users\Contracts;

use App\Modules\Kernel\Users\Users\UsersModel;

/**
 * How a new member joins: an invitation they accept, or nothing sent (they set a password with Forgot password).
 * Users asks it when it adds, creates or re-invites a member, and sign-in methods when an invited member first signs
 * in another way. Without a feature that invites (Invitations), nothing is sent: NoInvitations.
 */
interface Invitations
{
    /** Whether invitations are sent: else a new member is active at once. */
    public function sends(): bool;

    /** Sends $userId an invitation; `data.invitation_url` is its link. */
    public function send(int $userId): array;

    /** An invited member signing in another way (Google) accepts their open invitation; false when there is none. */
    public function acceptOnSignIn(UsersModel $user): bool;
}
