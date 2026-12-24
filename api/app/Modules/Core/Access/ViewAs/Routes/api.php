<?php

use App\Modules\Core\Access\ViewAs\ViewAsController;
use Illuminate\Support\Facades\Route;

// View as: a read-only session bound to the admin's token. Start, preview, users and options need
// Users.impersonate; current and exit are always open to the signed-in admin so a session can be left.
Route::middleware('auth:sanctum')->prefix('view-as')->group(function () {
    Route::get('current', [ViewAsController::class, 'current']);
    Route::post('exit', [ViewAsController::class, 'exit']);
    Route::post('start', [ViewAsController::class, 'start'])->middleware('permission:Users.impersonate');
    Route::get('preview', [ViewAsController::class, 'preview'])->middleware('permission:Users.impersonate');
    Route::get('users', [ViewAsController::class, 'users'])->middleware('permission:Users.impersonate');
    Route::get('options', [ViewAsController::class, 'options'])->middleware('permission:Users.impersonate');
});
