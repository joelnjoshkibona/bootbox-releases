<?php

use App\Modules\Core\Messages\Announcements\AnnouncementsController;
use Illuminate\Support\Facades\Route;

// Add Routes here

Route::middleware(['auth:sanctum', 'permission:Announcements.list'])->get('/announcements/list', [AnnouncementsController::class, 'listAnnouncements']);
Route::middleware(['auth:sanctum', 'permission:Announcements.bulkAction'])->post('/announcements/bulk-action', [AnnouncementsController::class, 'bulkAction']);

Route::middleware(['auth:sanctum', 'permission:Announcements.create'])->post('/announcements/create', [AnnouncementsController::class, 'createAnnouncements']);

Route::middleware(['auth:sanctum', 'permission:Announcements.view'])->get('/announcements/{uuid}/view', [AnnouncementsController::class, 'viewAnnouncements']);

Route::middleware(['auth:sanctum', 'permission:Announcements.edit'])->put('/announcements/{uuid}/edit', [AnnouncementsController::class, 'editAnnouncements']);

Route::middleware(['auth:sanctum', 'permission:Announcements.delete'])->delete('/announcements/{uuid}/delete', [AnnouncementsController::class, 'deleteAnnouncements']);

Route::middleware(['auth:sanctum', 'permission:Announcements.delete'])->get('/announcements/{uuid}/delete/check', [AnnouncementsController::class, 'deleteCheckAnnouncements']);

Route::middleware(['auth:sanctum', 'permission:Announcements.send'])->post('/announcements/{uuid}/send', [AnnouncementsController::class, 'sendAnnouncement']);
Route::middleware(['auth:sanctum', 'permission:Announcements.send'])->post('/announcements/{uuid}/schedule', [AnnouncementsController::class, 'scheduleAnnouncement']);

Route::middleware(['auth:sanctum', 'permission:Announcements.view'])->get('/announcements/{uuid}/skipped-csv', [AnnouncementsController::class, 'downloadSkippedCsv']);

// [generator:region:custom-routes:start]
// [generator:region:custom-routes:end]

Route::middleware(['auth:sanctum', 'permission:Announcements.view'])->get('/announcements/{uuid}/activity', [AnnouncementsController::class, 'activityHistory']);
