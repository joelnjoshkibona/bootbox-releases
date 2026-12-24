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
}
