<?php

use App\Modules\Kernel\Content\Media\MediaController;
use Illuminate\Support\Facades\Route;

// Add Routes here

Route::middleware(['auth:sanctum', 'permission:Media.list'])->get('/media/list', [MediaController::class, 'listMedia']);
Route::middleware(['auth:sanctum', 'permission:Media.bulkAction'])->post('/media/bulk-action', [MediaController::class, 'bulkAction']);

Route::middleware(['auth:sanctum', 'permission:Media.create', 'throttle:30,1,media'])->post('/media/create', [MediaController::class, 'createMedia']);
// A file attached in a form (FilePicker): any member may upload one for a form they can save; it is private to the
// organization, is only kept when the form saves it (unattached media is cleaned after 24 hours), and its uploader
// may see it. Media.create stays for uploading into the Media library itself.
Route::middleware(['auth:sanctum', 'throttle:30,1,media'])->post('/media/attach', [MediaController::class, 'createMedia']);

Route::middleware(['auth:sanctum', 'permission:Media.delete'])->delete('/media/{uuid}/delete', [MediaController::class, 'deleteMedia']);

Route::middleware(['auth:sanctum', 'permission:Media.delete'])->get('/media/{uuid}/delete/check', [MediaController::class, 'deleteCheckMedia']);

// [generator:region:custom-routes:start]
// Custom, non-standard endpoints — not expressible via module.json's features.backend
// (view = raw file stream, download = Range/ETag-aware file stream, info = JSON metadata).
// Media.view for all three, or the user who uploaded the file (a form's attachment, /media/attach): MediaController::mayOpen.
Route::middleware(['auth:sanctum'])->get('/media/{uuid}/view', [MediaController::class, 'viewMedia']);
Route::middleware(['auth:sanctum'])->get('/media/{uuid}/download', [MediaController::class, 'downloadMedia']);
Route::middleware(['auth:sanctum'])->get('/media/{uuid}/info', [MediaController::class, 'getMediaInfo']);
// [generator:region:custom-routes:end]

Route::middleware(['auth:sanctum', 'permission:Media.list'])->get('/media/{uuid}/activity', [MediaController::class, 'activityHistory']);
