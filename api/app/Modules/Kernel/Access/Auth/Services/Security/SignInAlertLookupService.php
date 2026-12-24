<?php

namespace App\Modules\Kernel\Access\Auth\Services\Security;

use App\Modules\Kernel\Access\Auth\SignInAlertModel;
use App\Platform\Services\BaseService;

/**
 * What a sign-in email's link is about, for the page it opens (no sign-in needed): the sign-in's details and whether the
 * link still works. An unknown link says nothing more than that.
 */
class SignInAlertLookupService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return ['token' => ['required', 'string', 'max:128']];
    }

    protected function process(array $valid, array $params): array
    {
        $alert = SignInAlertModel::query()->where('token_hash', SignInAlertModel::hash($valid['token']))->first();
        if (! $alert) {
            return $this->ok(['state' => 'invalid']);
        }

        return $this->ok([
            'state' => $alert->acted_at ? 'used' : ($alert->expires_at->isPast() ? 'expired' : 'valid'),
            'action' => $alert->action,
            'signed_in_at' => $alert->signed_in_at->toIso8601String(),
            'ip' => $alert->ip,
            'place' => $alert->place,
            'device_name' => $alert->device_name,
            'trusted' => $alert->trusted,
        ]);
    }
}
