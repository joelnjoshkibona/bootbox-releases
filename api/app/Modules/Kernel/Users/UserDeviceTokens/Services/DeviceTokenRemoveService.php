<?php

namespace App\Modules\Kernel\Users\UserDeviceTokens\Services;

use App\Modules\Kernel\Users\UserDeviceTokens\UserDeviceTokensModel;
use Illuminate\Support\Facades\Log;

class DeviceTokenRemoveService
{
    public function remove(int $userId, ?string $endpoint, ?string $token): bool
    {
        $query = UserDeviceTokensModel::where('user_id', $userId)
            ->where('is_active', true);

        if ($endpoint) {
            $query->where('endpoint', $endpoint);
        } elseif ($token) {
            $query->where('token', $token);
        } else {
            return false;
        }

        $record = $query->first();

        if (! $record) {
            Log::info("DeviceToken: Subscription not found for user #{$userId} during removal");

            return false;
        }

        $record->update([
            'is_active' => false,
            'updated_by_id' => $userId,
        ]);

        Log::info("DeviceToken: Deactivated subscription for user #{$userId}");

        return true;
    }
}
