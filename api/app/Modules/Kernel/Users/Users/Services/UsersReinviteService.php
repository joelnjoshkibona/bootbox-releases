<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\ApplicationException;

/**
 * The "reinvite" bulk action on Users: sends a fresh invitation to each ticked user who has not joined yet.
 * Someone who already joined is skipped with the reason, never re-invited (that would wipe their sign-in).
 */
class UsersReinviteService
{
    public function execute(array $data, array $params): array
    {
        $user = UsersModel::where('uuid', $params['uuid'] ?? '')->first();
        if (! $user) {
            throw new ApplicationException(__('messages.not_found', ['resource' => 'User']));
        }
        if ((string) $user->status_id !== StatusesModel::PENDING) {
            throw new ApplicationException(__('messages.already_joined'));
        }
        // pending because a reset link waits: an invitation would send a second, different way in
        if (app(UsersResetLink::class)->open([(int) $user->id])->isNotEmpty()) {
            throw new ApplicationException(__('messages.waiting_for_password'));
        }

        return app(UsersResendInvitationService::class)->execute([], $user->uuid);
    }
}
