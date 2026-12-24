<?php

use App\Modules\Core\Work\Calendar\CalendarController;
use Illuminate\Support\Facades\Route;

// the calendar (Calendar.list, every main role); each module's records need its own {Module}.list, checked per source.
Route::middleware(['auth:sanctum', 'permission:Calendar.list'])->get('/calendar', [CalendarController::class, 'index']);
