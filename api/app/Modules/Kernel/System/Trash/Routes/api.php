<?php

use App\Modules\Kernel\System\Trash\TrashController;
use Illuminate\Support\Facades\Route;

// the Trash page. Each module's records also need that module's list permission (TrashRecordsService).
Route::middleware(['auth:sanctum', 'permission:Trash.list'])->group(function () {
    Route::get('/trash/modules', [TrashController::class, 'listModules']);
    Route::get('/trash/list', [TrashController::class, 'listAll']);
    Route::get('/trash/{module}/list', [TrashController::class, 'listTrashed']);
});

Route::middleware(['auth:sanctum', 'permission:Trash.restore'])->group(function () {
    Route::post('/trash/{module}/{uuid}/restore', [TrashController::class, 'restore']);
    Route::post('/trash/{module}/restore-bulk', [TrashController::class, 'restoreBulk']);
});

Route::middleware(['auth:sanctum', 'permission:Trash.purge'])->group(function () {
    Route::delete('/trash/empty', [TrashController::class, 'emptyTrash']);
    Route::delete('/trash/{module}/{uuid}/force-delete', [TrashController::class, 'forceDelete']);
});
