<?php

use App\Modules\Core\Offline\Sync\SyncController;
use Illuminate\Support\Facades\Route;

// signed in; each module's own permissions are checked per change (list for the feed, create/edit/delete per push).
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/sync/changes', [SyncController::class, 'changes']);
    Route::post('/sync/push', [SyncController::class, 'push']);
});
