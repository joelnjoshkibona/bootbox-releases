<?php

use App\Modules\Custom\Work\Quotes\QuotesController;
use App\Modules\Custom\Work\Quotes\Services\QuotesCsv;
use App\Platform\Support\Export\ListExportController;
use Illuminate\Support\Facades\Route;

// Loaded under /api by the module loader. Each route names its permission.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/quotes/list', [QuotesController::class, 'list'])->middleware('permission:Quotes.list');
    Route::match(['get', 'post'], '/quotes/list/export', ListExportController::class)->defaults('csv', QuotesCsv::class)->middleware('permission:Quotes.list'); // the whole view as CSV: GET at once, POST as a run
    Route::post('/quotes/bulk-action', [QuotesController::class, 'bulkAction'])->middleware('permission:Quotes.bulkAction');
    Route::post('/quotes/create', [QuotesController::class, 'create'])->middleware('permission:Quotes.create');
    Route::get('/quotes/{uuid}/view', [QuotesController::class, 'view'])->middleware('permission:Quotes.view');
    Route::put('/quotes/{uuid}/edit', [QuotesController::class, 'edit'])->middleware('permission:Quotes.edit');
    Route::get('/quotes/{uuid}/delete/check', [QuotesController::class, 'deleteCheck'])->middleware('permission:Quotes.delete');
    Route::delete('/quotes/{uuid}/delete', [QuotesController::class, 'delete'])->middleware('permission:Quotes.delete');
    Route::get('/quotes/{uuid}/activity', [QuotesController::class, 'activityHistory'])->middleware('permission:Quotes.view');
});
