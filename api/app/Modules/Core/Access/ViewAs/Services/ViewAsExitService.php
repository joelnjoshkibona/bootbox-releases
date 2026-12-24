<?php

namespace App\Modules\Core\Access\ViewAs\Services;

use App\Modules\Core\Access\ViewAs\ImpersonationSessionsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

/** POST /view-as/exit: closes the open session of this token. Safe to call when none is open. */
class ViewAsExitService
{
    public function execute(array $data = []): array
    {
        return $this->process();
    }

    public function process(): array
    {
        /** @var UsersModel $admin */
        $admin = Auth::user();
        $token = $admin->currentAccessToken();
        $closed = 0;

        if ($token instanceof PersonalAccessToken) {
            foreach (ImpersonationSessionsModel::withoutGlobalScopes()->where('token_id', $token->id)->whereNull('ended_at')->get() as $session) {
                $session->update(['ended_at' => now()]);
                app(ViewAsStartService::class)->log('exit', $admin, $session, __('messages.view_as_log_exit'));
                $closed++;
            }
        }

        return ['ended' => $closed > 0];
    }
}
