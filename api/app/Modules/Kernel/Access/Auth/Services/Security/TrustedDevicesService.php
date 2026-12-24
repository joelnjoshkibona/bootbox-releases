<?php

namespace App\Modules\Kernel\Access\Auth\Services\Security;

use App\Modules\Kernel\Access\Auth\TrustedDeviceModel;
use App\Platform\Services\BaseService;
use Illuminate\Support\Facades\Auth;

/**
 * The signed-in user's trusted devices: the browsers and phones that skip the second step for 30 days. Listed newest
 * use first; an expired one is no longer trusted and is left out.
 */
class TrustedDevicesService extends BaseService
{
    protected function process(array $valid, array $params): array
    {
        $devices = TrustedDeviceModel::query()
            ->where('user_id', Auth::id())
            ->where('expires_at', '>', now())
            ->orderByDesc('last_used_at')
            ->get()
            ->map(fn (TrustedDeviceModel $d) => [
                'id' => $d->id,
                'device_name' => $d->device_name,
                'ip' => $d->ip,
                'last_used_at' => $d->last_used_at?->toIso8601String(),
                'trusted_since' => $d->created_at?->toIso8601String(),
                'expires_at' => $d->expires_at->toIso8601String(),
            ])
            ->values()
            ->all();

        return $this->ok($devices);
    }
}
