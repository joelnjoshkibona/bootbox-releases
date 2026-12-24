<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\Users\Contracts\Invitations;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;

class UsersResendInvitationService
{
    public function execute(array $data, string $uuid, array $params = []): array
    {
        try {
            return $this->process($data, $uuid, $params);
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            throw $e;
        }
    }

    /**
     * Forces the user back to PENDING (tokens are wiped by UsersObserver
     * reacting to that status change, see UsersObserver::updated()) and
     * dispatches a fresh invitation link.
     */
    protected function process(array $data, string $uuid, array $params = []): array
    {
        $user = UsersModel::where('uuid', $uuid)->firstOrFail();
        if (app(UsersResetLink::class)->open([(int) $user->id])->isNotEmpty()) {
            return Helpers::error(__('messages.waiting_for_password'), 422);
        }
        $invitations = app(Invitations::class);
        if (! $invitations->sends()) {
            return Helpers::error(__('auth.invitations_off'), 422); // they set a password with Forgot password
        }
        $user->update([
            'status_id' => StatusesModel::PENDING,
            'password_set_at' => null,
        ]);
        $invitations->send($user->id);

        return Helpers::success(null, __('auth.invitation_resent'));
    }
}
