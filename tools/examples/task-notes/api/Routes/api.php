<?php

use App\Modules\Custom\Work\TaskNotes\Services\TaskNotesCsv;
use App\Modules\Custom\Work\TaskNotes\TaskNotesController;
use App\Platform\Support\Export\ListExportController;
use Illuminate\Support\Facades\Route;

// Loaded under /api by the module loader. Each route names its permission.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/task-notes/list', [TaskNotesController::class, 'list'])->middleware('permission:TaskNotes.list');
    Route::match(['get', 'post'], '/task-notes/list/export', ListExportController::class)->defaults('csv', TaskNotesCsv::class)->middleware('permission:TaskNotes.list'); // the whole view as CSV: GET at once, POST as a run
    Route::post('/task-notes/bulk-action', [TaskNotesController::class, 'bulkAction'])->middleware('permission:TaskNotes.bulkAction');
    Route::post('/task-notes/create', [TaskNotesController::class, 'create'])->middleware('permission:TaskNotes.create');
    Route::get('/task-notes/{uuid}/view', [TaskNotesController::class, 'view'])->middleware('permission:TaskNotes.view');
    Route::put('/task-notes/{uuid}/edit', [TaskNotesController::class, 'edit'])->middleware('permission:TaskNotes.edit');
    Route::get('/task-notes/{uuid}/delete/check', [TaskNotesController::class, 'deleteCheck'])->middleware('permission:TaskNotes.delete');
    Route::delete('/task-notes/{uuid}/delete', [TaskNotesController::class, 'delete'])->middleware('permission:TaskNotes.delete');
    Route::get('/task-notes/{uuid}/activity', [TaskNotesController::class, 'activityHistory'])->middleware('permission:TaskNotes.view');
});
