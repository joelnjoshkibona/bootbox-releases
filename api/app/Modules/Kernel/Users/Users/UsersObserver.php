<?php

namespace App\Modules\Kernel\Users\Users;

use App\Modules\Kernel\Content\Statuses\StatusesModel;

class UsersObserver
{
    public function updated(UsersModel $user): void
    {
        if ($user->wasChanged('status_id') && (int) $user->status_id !== (int) StatusesModel::ACTIVE) {
            $user->tokens()->delete();
        }
    }

    /** A deleted user's sessions end with them, and do not come back when they are restored. */
    public function deleted(UsersModel $user): void
    {
        $user->tokens()->delete();
    }
}
