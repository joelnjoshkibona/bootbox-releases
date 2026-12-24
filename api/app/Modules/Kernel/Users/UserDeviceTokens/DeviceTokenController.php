<?php

namespace App\Modules\Kernel\Users\UserDeviceTokens;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Users\UserDeviceTokens\Services\DeviceTokenRegisterService;
use App\Modules\Kernel\Users\UserDeviceTokens\Services\DeviceTokenRemoveService;
use App\Platform\Support\Helpers;
use Illuminate\Http\Request;

class DeviceTokenController extends Controller
{
    public function register(Request $request)
    {
        $platform = $request->input('platform', 'web');

        if ($platform === 'web') {
            // Web Push subscription
            $request->validate([
                'endpoint' => 'required|string',
                'p256dh' => 'required|string',
                'auth' => 'required|string',
                'platform' => 'required|string|in:web',
                'device_name' => 'nullable|string|max:255',
            ]);
        } else {
            // Native push (Android/iOS FCM token)
            $request->validate([
                'token' => 'required|string',
                'platform' => 'required|string|in:android,ios',
                'device_name' => 'nullable|string|max:255',
            ]);
        }

        $service = app(DeviceTokenRegisterService::class);
        $record = $service->register(
            $request->user()->id,
            $request->only(['token', 'endpoint', 'p256dh', 'auth', 'platform', 'device_name'])
        );

        return response()->json(Helpers::success(
            $record,
            'Device token registered'
        ));
    }

    public function remove(Request $request)
    {
        // Accept either endpoint (web) or token (native)
        $request->validate([
            'endpoint' => 'required_without:token|nullable|string',
            'token' => 'required_without:endpoint|nullable|string',
        ]);

        $service = app(DeviceTokenRemoveService::class);
        $removed = $service->remove(
            $request->user()->id,
            $request->input('endpoint'),
            $request->input('token')
        );

        return response()->json(Helpers::success(
            ['removed' => $removed],
            $removed ? 'Device token removed' : __('messages.not_found', ['resource' => 'Token'])
        ));
    }
}
