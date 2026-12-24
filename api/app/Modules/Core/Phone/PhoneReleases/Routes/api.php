<?php

use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesController;
use Illuminate\Support\Facades\Route;

// Add Routes here

Route::middleware(['auth:sanctum', 'permission:PhoneReleases.list'])->get('/phone-releases/list', [PhoneReleasesController::class, 'listPhoneReleases']);
Route::middleware(['auth:sanctum', 'permission:PhoneReleases.bulkAction'])->post('/phone-releases/bulk-action', [PhoneReleasesController::class, 'bulkAction']);

Route::middleware(['auth:sanctum', 'permission:PhoneReleases.create'])->post('/phone-releases/create', [PhoneReleasesController::class, 'createPhoneReleases']);

Route::middleware(['auth:sanctum', 'permission:PhoneReleases.view'])->get('/phone-releases/{uuid}/view', [PhoneReleasesController::class, 'viewPhoneReleases']);

Route::middleware(['auth:sanctum', 'permission:PhoneReleases.edit'])->put('/phone-releases/{uuid}/edit', [PhoneReleasesController::class, 'editPhoneReleases']);

Route::middleware(['auth:sanctum', 'permission:PhoneReleases.delete'])->delete('/phone-releases/{uuid}/delete', [PhoneReleasesController::class, 'deletePhoneReleases']);

Route::middleware(['auth:sanctum', 'permission:PhoneReleases.delete'])->get('/phone-releases/{uuid}/delete/check', [PhoneReleasesController::class, 'deleteCheckPhoneReleases']);

// [generator:region:custom-routes:start]
// Public endpoints (no auth) — called by the phone app before sign-in
Route::get('/mobile/ota/check', [PhoneReleasesController::class, 'checkUpdate']);
// the phone app's own check, {latest, minimum, url}.
Route::get('/app/version', [PhoneReleasesController::class, 'appVersion']);
Route::get('/mobile/ota/download/{version}', [PhoneReleasesController::class, 'download']);
Route::get('/mobile/apk/download/{version}', [PhoneReleasesController::class, 'downloadApk']);
// Must stay ABOVE /mobile/release/{version} -- Laravel matches routes in
// registration order, and "latest" would otherwise be swallowed by that
// route's {version} segment.
Route::get('/mobile/release/latest', [PhoneReleasesController::class, 'latestReleaseInfo']);
Route::get('/mobile/release/{version}', [PhoneReleasesController::class, 'publicReleaseInfo']);
Route::get('/mobile/changelog', [PhoneReleasesController::class, 'changelog']);

// [generator:region:custom-routes:end]

Route::middleware(['auth:sanctum', 'permission:PhoneReleases.view'])->get('/phone-releases/{uuid}/activity', [PhoneReleasesController::class, 'activityHistory']);
