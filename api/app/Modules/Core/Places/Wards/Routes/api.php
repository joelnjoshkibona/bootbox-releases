<?php

use App\Modules\Core\Places\Wards\WardsController;
use Illuminate\Support\Facades\Route;

// Add Routes here

Route::middleware(['auth:sanctum', 'permission:Wards.list'])->get('/wards/list', [WardsController::class, 'listWards']);
Route::middleware(['auth:sanctum', 'permission:Wards.bulkAction'])->post('/wards/bulk-action', [WardsController::class, 'bulkAction']);

Route::middleware(['auth:sanctum', 'permission:Wards.create'])->post('/wards/create', [WardsController::class, 'createWards']);

Route::middleware(['auth:sanctum', 'permission:Wards.view'])->get('/wards/{uuid}/view', [WardsController::class, 'viewWards']);

Route::middleware(['auth:sanctum', 'permission:Wards.edit'])->put('/wards/{uuid}/edit', [WardsController::class, 'editWards']);

Route::middleware(['auth:sanctum', 'permission:Wards.delete'])->delete('/wards/{uuid}/delete', [WardsController::class, 'deleteWards']);

Route::middleware(['auth:sanctum', 'permission:Wards.delete'])->get('/wards/{uuid}/delete/check', [WardsController::class, 'deleteCheckWards']);

// [generator:region:custom-routes:start]
// [generator:region:custom-routes:end]

Route::middleware(['auth:sanctum', 'permission:Wards.view'])->get('/wards/{uuid}/activity', [WardsController::class, 'activityHistory']);
