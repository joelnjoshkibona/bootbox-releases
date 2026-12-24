<?php

use App\Modules\Kernel\Content\Help\HelpController;
use Illuminate\Support\Facades\Route;

// every signed-in user may read the guide; no permission.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/help', [HelpController::class, 'index']);
    Route::get('/help/shots/{file}', [HelpController::class, 'shot']);
    Route::get('/help/{id}', [HelpController::class, 'show']);
});
