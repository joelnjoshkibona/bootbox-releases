<?php

use App\Modules\Custom\Work\Scenarios\ScenariosController;
use Illuminate\Support\Facades\Route;

// Loaded under /api by the module loader. A route of the product's own, on the platform's users.
Route::middleware('auth:sanctum')->group(function () {
    Route::post('/scenarios/users/{uuid}/id-card', [ScenariosController::class, 'idCard'])->middleware('permission:Scenarios.printIdCard');
});
