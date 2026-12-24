<?php

use App\Modules\Kernel\Places\LocationTypes\LocationTypesController;
use Illuminate\Support\Facades\Route;

// Add Routes here

Route::middleware(['auth:sanctum', 'permission:LocationTypes.list'])->get('/location-types/list', [LocationTypesController::class, 'listLocationTypes']);
Route::middleware(['auth:sanctum', 'permission:LocationTypes.bulkAction'])->post('/location-types/bulk-action', [LocationTypesController::class, 'bulkAction']);

Route::middleware(['auth:sanctum', 'permission:LocationTypes.create'])->post('/location-types/create', [LocationTypesController::class, 'createLocationTypes']);

Route::middleware(['auth:sanctum', 'permission:LocationTypes.view'])->get('/location-types/{uuid}/view', [LocationTypesController::class, 'viewLocationTypes']);

Route::middleware(['auth:sanctum', 'permission:LocationTypes.edit'])->put('/location-types/{uuid}/edit', [LocationTypesController::class, 'editLocationTypes']);

Route::middleware(['auth:sanctum', 'permission:LocationTypes.delete'])->delete('/location-types/{uuid}/delete', [LocationTypesController::class, 'deleteLocationTypes']);

Route::middleware(['auth:sanctum', 'permission:LocationTypes.delete'])->get('/location-types/{uuid}/delete/check', [LocationTypesController::class, 'deleteCheckLocationTypes']);

// [generator:region:custom-routes:start]
// [generator:region:custom-routes:end]

Route::middleware(['auth:sanctum', 'permission:LocationTypes.view'])->get('/location-types/{uuid}/activity', [LocationTypesController::class, 'activityHistory']);
