<?php

use App\Modules\Custom\Work\Products\ProductsController;
use App\Modules\Custom\Work\Products\Services\ProductsCsv;
use App\Platform\Support\Export\ListExportController;
use Illuminate\Support\Facades\Route;

// Loaded under /api by the module loader. Each route names its permission.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/products/list', [ProductsController::class, 'list'])->middleware('permission:Products.list');
    Route::match(['get', 'post'], '/products/list/export', ListExportController::class)->defaults('csv', ProductsCsv::class)->middleware('permission:Products.list'); // the whole view as CSV: GET at once, POST as a run
    Route::post('/products/bulk-action', [ProductsController::class, 'bulkAction'])->middleware('permission:Products.bulkAction');
    Route::post('/products/create', [ProductsController::class, 'create'])->middleware('permission:Products.create');
    Route::get('/products/{uuid}/view', [ProductsController::class, 'view'])->middleware('permission:Products.view');
    Route::put('/products/{uuid}/edit', [ProductsController::class, 'edit'])->middleware('permission:Products.edit');
    Route::get('/products/{uuid}/delete/check', [ProductsController::class, 'deleteCheck'])->middleware('permission:Products.delete');
    Route::delete('/products/{uuid}/delete', [ProductsController::class, 'delete'])->middleware('permission:Products.delete');
    Route::get('/products/{uuid}/activity', [ProductsController::class, 'activityHistory'])->middleware('permission:Products.view');
});
