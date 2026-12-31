<?php

namespace App\Modules\Kernel\Access\Auth\Services\Security;

use App\Modules\Kernel\Access\Auth\TrustedDeviceModel;
use App\Platform\Services\BaseService;
use Illuminate\Support\Facades\Auth;

/** Forgets one trusted device (params `id`) or all of them: their next sign-in asks for the second step again. */
class TrustedDevicesForgetService extends BaseService
{
    protected function process(array $valid, array $params): array
    {
        $forgotten = TrustedDeviceModel::query()
            ->where('user_id', Auth::id())
            ->when(isset($params['id']), fn ($q) => $q->whereKey((int) $params['id']))
            ->delete();

        return $this->ok(['forgotten' => $forgotten], $forgotten === 1 ? 'That device is forgotten.' : __(':count devices are forgotten.', ['count' => $forgotten]));
    }
}
