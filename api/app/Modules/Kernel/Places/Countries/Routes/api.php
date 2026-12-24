<?php

use App\Modules\Kernel\Places\Countries\CountriesController;
use Illuminate\Support\Facades\Route;

// Add Routes here

Route::middleware(['auth:sanctum', 'permission:Countries.list'])->get('/countries/list', [CountriesController::class, 'listCountries']);
Route::middleware(['auth:sanctum', 'permission:Countries.bulkAction'])->post('/countries/bulk-action', [CountriesController::class, 'bulkAction']);

Route::middleware(['auth:sanctum', 'permission:Countries.create'])->post('/countries/create', [CountriesController::class, 'createCountries']);

Route::middleware(['auth:sanctum', 'permission:Countries.view'])->get('/countries/{uuid}/view', [CountriesController::class, 'viewCountries']);

Route::middleware(['auth:sanctum', 'permission:Countries.edit'])->put('/countries/{uuid}/edit', [CountriesController::class, 'editCountries']);

Route::middleware(['auth:sanctum', 'permission:Countries.delete'])->delete('/countries/{uuid}/delete', [CountriesController::class, 'deleteCountries']);

Route::middleware(['auth:sanctum', 'permission:Countries.delete'])->get('/countries/{uuid}/delete/check', [CountriesController::class, 'deleteCheckCountries']);

// [generator:region:custom-routes:start]
Route::middleware(['auth:sanctum', 'permission:Countries.updateCountryCodes'])->post('/countries/{uuid}/update-codes', [CountriesController::class, 'viewUpdateCountryCodes']);
// [generator:region:custom-routes:end]

Route::middleware(['auth:sanctum', 'permission:Countries.view'])->get('/countries/{uuid}/activity', [CountriesController::class, 'activityHistory']);
