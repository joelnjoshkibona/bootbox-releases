<?php

use App\Modules\Kernel\System\Drafts\DraftsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum'])->post('/drafts/save', [DraftsController::class, 'save']);
Route::middleware(['auth:sanctum'])->get('/drafts/find', [DraftsController::class, 'find']);
Route::middleware(['auth:sanctum'])->get('/drafts/for-context', [DraftsController::class, 'listForContext']);
Route::middleware(['auth:sanctum'])->get('/drafts', [DraftsController::class, 'listMine']);
Route::middleware(['auth:sanctum'])->delete('/drafts/{uuid}', [DraftsController::class, 'discard']);
