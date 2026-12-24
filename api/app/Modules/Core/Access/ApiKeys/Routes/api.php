<?php

use App\Modules\Core\Access\ApiKeys\ApiKeysController;
use Illuminate\Support\Facades\Route;

// the API keys page (the avatar menu); its own routes are never open to keys.
// GET /api-keys/me is the one platform route open to every key: which key is calling, as whom, where.
Route::middleware(['auth:sanctum', 'apikey'])->get('api-keys/me', [ApiKeysController::class, 'me']);

Route::middleware('auth:sanctum')->prefix('api-keys')->group(function () {
    Route::get('/', [ApiKeysController::class, 'index'])->middleware('permission:ApiKeys.list');
    Route::post('/', [ApiKeysController::class, 'store'])->middleware('permission:ApiKeys.create');
    Route::delete('{uuid}', [ApiKeysController::class, 'destroy'])->middleware('permission:ApiKeys.delete');
});
