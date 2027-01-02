<?php

use App\Http\Controllers\Native\UpdateController;
use App\Local\Http\DraftsController;
use App\Local\Http\LocalController;
use App\Local\Http\LockController;
use App\Local\Http\PiecesController;
use App\Local\Http\RemindersController;
use App\Local\Http\TrailController;
use Illuminate\Support\Facades\Route;

/*
 * the phone's own data, for the interface's data layer in on-the-phone and sync modes (connected mode keeps
 * nothing here: these answer 404). Reachable only from this app.
 */
Route::prefix('local')->group(function () {
    // the PIN lock works in every data mode, so these come before the per-module routes
    Route::get('/lock', [LockController::class, 'status']);
    Route::post('/lock/pin', [LockController::class, 'set']);
    Route::post('/lock/verify', [LockController::class, 'verify']);
    Route::post('/lock/clear', [LockController::class, 'clear']);

    // B5: unfinished forms survive a kill, in every data mode
    Route::get('/drafts', [DraftsController::class, 'index']);
    Route::get('/drafts/{key}', [DraftsController::class, 'show']);
    Route::put('/drafts/{key}', [DraftsController::class, 'save']);
    Route::delete('/drafts/{key}', [DraftsController::class, 'forget']);
    Route::delete('/drafts', [DraftsController::class, 'forgetAll']);
    // B5: reminders (the alarms plugin) and what Android lets through, in every data mode
    Route::get('/reminders/status', [RemindersController::class, 'status']);
    Route::post('/reminders/plan', [RemindersController::class, 'plan']);
    Route::post('/reminders/test', [RemindersController::class, 'test']);
    Route::post('/reminders/request-notifications', [RemindersController::class, 'requestNotifications']);
    Route::post('/reminders/open-settings', [RemindersController::class, 'openSettings']);
    // where this phone was, when the app records it (APP_LOCATION_TRAIL; 404 otherwise), in every data mode
    Route::prefix('trail')->controller(TrailController::class)->group(function () {
        Route::get('/status', 'status');
        Route::post('/permission', 'permission');
        Route::post('/start', 'start');
        Route::post('/stop', 'stop');
        Route::post('/wake', 'wake');
        Route::get('/day', 'day');
        Route::delete('/', 'delete');
        Route::post('/forget', 'forget');
        Route::post('/open-settings', 'openSettings');
    });

    Route::get('/sync/state', [LocalController::class, 'syncState']);
    Route::get('/sync/outbox', [LocalController::class, 'outbox']);
    Route::post('/sync/results', [LocalController::class, 'results']);
    Route::post('/sync/changes', [LocalController::class, 'changes']);
    Route::post('/sync/forget', [LocalController::class, 'forget']);
    Route::post('/sync/queue/{ulid}/{choice}', [LocalController::class, 'decide'])->whereIn('choice', ['keep-mine', 'use-theirs', 'retry', 'discard']);
    Route::post('/backup', [LocalController::class, 'backup']);
    Route::get('/backup/{name}', [LocalController::class, 'download']);
    Route::post('/restore', [LocalController::class, 'restore']);
    // files for media columns (a photo taken offline; every file with no server)
    Route::post('/files', [LocalController::class, 'putFile']);
    Route::get('/files/{id}', [LocalController::class, 'file'])->where('id', '[0-9a-z]{26}');
    // a file too large for one message: sent and read in pieces
    Route::get('/files/{id}/part', [PiecesController::class, 'part'])->where('id', '[0-9a-z]{26}');
    Route::post('/pieces/{key}', [PiecesController::class, 'put'])->whereUuid('key');
    Route::post('/pieces/{key}/done', [PiecesController::class, 'keep'])->whereUuid('key');

    Route::get('/{module}/list', [LocalController::class, 'list']);
    Route::get('/{module}/{id}/view', [LocalController::class, 'view']);
    Route::post('/{module}/save', [LocalController::class, 'save']);
    Route::delete('/{module}/{id}/delete', [LocalController::class, 'delete']);
    // a record action on the phone: its declared changes applied here, queued in sync mode
    Route::post('/{module}/{id}/action', [LocalController::class, 'action']);
});

// updates from the public download page (APP_UPDATE_FEED), in every data mode. The interface asks and shows; the APK's
// address and SHA-256 never leave this server, and a download always uses the feed read here at that moment.
Route::prefix('native/update')->controller(UpdateController::class)->group(function () {
    Route::get('check', 'check');
    Route::post('download', 'download');
    Route::post('cancel', 'cancel');
    Route::post('install', 'install');
    // bundle updates (the app's own files for this APK), in both update sources
    Route::get('bundle/installed', 'bundleInstalled');
    Route::post('bundle/download', 'bundleDownload');
    Route::post('bundle/restart', 'bundleRestart');
    Route::post('bundle/reset', 'bundleReset');
});
