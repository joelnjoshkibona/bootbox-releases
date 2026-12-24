<?php

use App\Modules\Core\Work\Reports\ReportsController;
use App\Modules\Core\Work\Reports\ReportViewerController;
use Illuminate\Support\Facades\Route;

// Add Routes here

Route::middleware(['auth:sanctum', 'permission:Reports.list'])->get('/reports/list', [ReportsController::class, 'listReports']);
Route::middleware(['auth:sanctum', 'permission:Reports.bulkAction'])->post('/reports/bulk-action', [ReportsController::class, 'bulkAction']);

Route::middleware(['auth:sanctum', 'permission:Reports.create'])->post('/reports/create', [ReportsController::class, 'createReports']);

Route::middleware(['auth:sanctum', 'permission:Reports.view'])->get('/reports/{uuid}/view', [ReportsController::class, 'viewReports']);

// No edit route: a report's type/params describe a job that's already queued
// or running by the time a row exists -- there is nothing about it a user
// could sensibly change after submission. ReportsEditService/editReports
// stay generated but unrouted (matches this app's convention for
// generated-but-intentionally-unreachable endpoints, e.g. NotificationActions'
// delete routes).

Route::middleware(['auth:sanctum', 'permission:Reports.delete'])->delete('/reports/{uuid}/delete', [ReportsController::class, 'deleteReports']);

Route::middleware(['auth:sanctum', 'permission:Reports.delete'])->get('/reports/{uuid}/delete/check', [ReportsController::class, 'deleteCheckReports']);

// [generator:region:custom-routes:start]
// the report viewer. Reports are definitions the modules declare in module.json ("reports"); each also
// needs its own permission (ReportViewerController::report). Before the {uuid} routes so "catalog"/"view" never
// read as a report run's uuid.
Route::middleware(['auth:sanctum', 'permission:Reports.list'])->prefix('reports')->controller(ReportViewerController::class)->group(function () {
    Route::get('/catalog', 'catalog');
    Route::get('/view/{key}', 'definition')->where('key', '[A-Za-z0-9_-]+');
    Route::get('/view/{key}/rows', 'rows')->where('key', '[A-Za-z0-9_-]+');
    Route::get('/view/{key}/aggregate', 'aggregate')->where('key', '[A-Za-z0-9_-]+');
    Route::get('/view/{key}/counts', 'counts')->where('key', '[A-Za-z0-9_-]+');
    Route::get('/view/{key}/export', 'export')->where('key', '[A-Za-z0-9_-]+');
    Route::get('/view/{key}/chart', 'chart')->where('key', '[A-Za-z0-9_-]+');
    Route::post('/view/{key}/views', 'createView')->where('key', '[A-Za-z0-9_-]+');
    Route::put('/view/{key}/views/{uuid}', 'updateView')->where('key', '[A-Za-z0-9_-]+');
    Route::delete('/view/{key}/views/{uuid}', 'deleteView')->where('key', '[A-Za-z0-9_-]+');
    Route::post('/view/{key}/run', 'run')->where('key', '[A-Za-z0-9_-]+');
    // a user's own runs (My exports and reports; their page, Run again, Cancel, the file).
    Route::get('/runs', 'myRuns');
    Route::get('/runs/{uuid}', 'showRun');
    Route::post('/runs/{uuid}/rerun', 'rerun');
    Route::post('/runs/{uuid}/cancel', 'cancelRun');
    Route::get('/runs/{uuid}/download', 'downloadRun');
});
// Streams the generated file once a report has completed -- proxies to
// MediaService the same way every other download in this app already does.
Route::middleware(['auth:sanctum', 'permission:Reports.view'])->get('/reports/{uuid}/download', [ReportsController::class, 'downloadReports']);
// [generator:region:custom-routes:end]

Route::middleware(['auth:sanctum', 'permission:Reports.view'])->get('/reports/{uuid}/activity', [ReportsController::class, 'activityHistory']);
