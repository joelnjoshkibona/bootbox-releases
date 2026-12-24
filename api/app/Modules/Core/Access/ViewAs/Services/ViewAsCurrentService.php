<?php

namespace App\Modules\Core\Access\ViewAs\Services;

use App\Modules\Core\Access\ViewAs\ImpersonationSessionsModel;
use App\Modules\Core\Access\ViewAs\ViewAsPresenter;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\PersonalAccessToken;

/** GET /view-as/current: the open session of this token, or null. Always answered as the real admin. */
class ViewAsCurrentService
{
    public function execute(array $data = []): ?array
    {
        $token = Auth::user()?->currentAccessToken();
        if (! $token instanceof PersonalAccessToken) {
            return null;
        }

        $session = ImpersonationSessionsModel::withoutGlobalScopes()
            ->where('token_id', $token->id)->whereNull('ended_at')->latest('id')->first();

        return $session ? ViewAsPresenter::current($session) : null;
    }
}
