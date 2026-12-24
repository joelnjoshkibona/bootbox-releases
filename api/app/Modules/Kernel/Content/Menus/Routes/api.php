<?php

use App\Modules\Kernel\Content\Menus\MenusController;
use Illuminate\Support\Facades\Route;

// Add Routes here

Route::middleware(['auth:sanctum'])->get('/menus/mine', [MenusController::class, 'mine']);
Route::middleware(['auth:sanctum'])->get('/menus/list', [MenusController::class, 'list']);
Route::middleware(['auth:sanctum', 'permission:Menus.list'])->get('/menus/list-all', [MenusController::class, 'listAll']);

Route::middleware(['auth:sanctum', 'permission:Menus.create'])->post('/menus/create', [MenusController::class, 'createMenus']);

Route::middleware(['auth:sanctum', 'permission:Menus.view'])->get('/menus/{uuid}/view', [MenusController::class, 'viewMenus']);

Route::middleware(['auth:sanctum', 'permission:Menus.edit'])->put('/menus/{uuid}/edit', [MenusController::class, 'editMenus']);

Route::middleware(['auth:sanctum', 'permission:Menus.delete'])->delete('/menus/{uuid}/delete', [MenusController::class, 'deleteMenus']);

Route::middleware(['auth:sanctum', 'permission:Menus.edit'])->post('/menus/reorder', [MenusController::class, 'reorderMenus']);

Route::middleware(['auth:sanctum', 'permission:Menus.list'])->get('/menus/access-check', [MenusController::class, 'accessCheck']);
Route::middleware(['auth:sanctum', 'permission:Menus.view'])->get('/menus/{uuid}/activity', [MenusController::class, 'activityHistory']);

// [generator:region:custom-routes:start]
// [generator:region:custom-routes:end]
