<?php

use App\Modules\Kernel\Users\UserDeviceTokens\DeviceTokenController;
use Illuminate\Support\Facades\Route;

// Device token management (auth-only, no permission gate — any authenticated user manages their own tokens)
Route::middleware(['auth:sanctum'])
    ->post('/device-tokens/register', [DeviceTokenController::class, 'register']);

Route::middleware(['auth:sanctum'])
    ->delete('/device-tokens/remove', [DeviceTokenController::class, 'remove']);
