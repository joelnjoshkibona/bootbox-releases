<?php

namespace App\Modules\Core\Users\UserInvitations\Providers;

use App\Modules\Core\Users\UserInvitations\UserInvitationsSender;
use App\Modules\Kernel\Users\Users\Contracts\Invitations;
use Illuminate\Support\ServiceProvider;

/** While Invitations is on, a new member joins by an invitation. */
class UserInvitationsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Invitations::class, UserInvitationsSender::class);
    }
}
