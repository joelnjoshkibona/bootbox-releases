<?php

use App\Modules\Core\Work\Imports\ImportsController;
use Illuminate\Support\Facades\Route;

// A module's import: /imports/{Module}/…, the module's own {Module}.import checked by the controller (the module is
// named in the address, as /select/{Module} names it).
Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('/imports/{module}/template', [ImportsController::class, 'template']);
    Route::post('/imports/{module}/read', [ImportsController::class, 'read']);
    Route::post('/imports/{module}/values', [ImportsController::class, 'values']);
    Route::post('/imports/{module}/check', [ImportsController::class, 'check']);
    Route::post('/imports/{module}/start', [ImportsController::class, 'start']);
});
