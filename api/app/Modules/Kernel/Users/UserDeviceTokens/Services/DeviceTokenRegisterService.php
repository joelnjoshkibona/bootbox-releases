<?php

namespace App\Modules\Kernel\Users\UserDeviceTokens\Services;

use App\Modules\Kernel\Users\UserDeviceTokens\UserDeviceTokensModel;
use Illuminate\Support\Facades\Log;

class DeviceTokenRegisterService
{
    public function register(int $userId, array $data): UserDeviceTokensModel
    {
        $platform = $data['platform'] ?? 'web';
        $deviceName = $data['device_name'] ?? null;
        $isWeb = $platform === 'web';

        // Web Push: match by endpoint. Native: match by FCM token.
        $existing = UserDeviceTokensModel::withTrashed()
            ->when($isWeb, fn ($q) => $q->where('endpoint', $data['endpoint']))
            ->when(! $isWeb, fn ($q) => $q->where('token', $data['token']))
            ->first();

        $fields = [
            'user_id' => $userId,
            'platform' => $platform,
            'device_name' => $deviceName,
            'is_active' => true,
            'last_used_at' => now(),
        ];

        if ($isWeb) {
            $fields['endpoint'] = $data['endpoint'];
            $fields['p256dh'] = $data['p256dh'];
            $fields['auth_key'] = $data['auth'];
        } else {
            $fields['token'] = $data['token'];
        }

        if ($existing) {
            $existing->update([...$fields, 'updated_by_id' => $userId, 'deleted_at' => null]);
            Log::info("DeviceToken: Updated existing {$platform} subscription for user #{$userId}");

            return $existing->fresh();
        }

        $record = UserDeviceTokensModel::create([...$fields, 'created_by_id' => $userId]);
        Log::info("DeviceToken: Registered new {$platform} subscription for user #{$userId}");

        return $record;
    }
}
