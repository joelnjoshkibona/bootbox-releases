<?php

use App\Modules\Kernel\Organizations\Organizations\OrganizationsController;
use Illuminate\Support\Facades\Route;

// the org picker's endpoints. They need a signed-in user but no X-Organization header.
Route::middleware('auth:sanctum')->prefix('organizations')->group(function () {
    Route::get('mine', [OrganizationsController::class, 'mine']);
    Route::post('enter', [OrganizationsController::class, 'enter']);
    Route::get('slug-available', [OrganizationsController::class, 'slugAvailable']);
    // Any active signed-in user may start an organization; limited to 5 an hour.
    Route::post('create', [OrganizationsController::class, 'create'])->middleware('throttle:organizations-create');
});

// the current organization's settings and its name / address (X-Organization header required).
Route::middleware(['auth:sanctum', 'permission:Settings.list'])->get('/organization/settings', [OrganizationsController::class, 'showSettings']);
Route::middleware(['auth:sanctum', 'permission:Settings.edit'])->patch('/organization/settings', [OrganizationsController::class, 'updateSettings']);
Route::middleware(['auth:sanctum', 'permission:Settings.edit'])->patch('/organization', [OrganizationsController::class, 'edit']);
