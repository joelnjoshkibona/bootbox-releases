<?php

use App\Local\Debug\DatabaseViewerController;
use Illuminate\Support\Facades\Route;

// DEBUG BUILDS ONLY: loaded by AppServiceProvider only when APP_DEBUG is true; never in a release bundle.
Route::middleware('api')->prefix('api/local/debug')->group(function () {
    Route::post('/database-viewer/start', [DatabaseViewerController::class, 'start']);
    Route::post('/database-viewer/stop', [DatabaseViewerController::class, 'stop']);
});
