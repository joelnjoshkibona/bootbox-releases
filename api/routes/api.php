<?php

use App\Platform\Http\ListCountsController;
use App\Platform\Http\SelectController;
use App\Platform\Support\Search\SearchController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Register select endpoints
SelectController::registerRoutes();

// Register global search
SearchController::registerRoutes();

// Register list-counts endpoint (value counts for filter chips/rails)
ListCountsController::registerRoutes();

// Logs Module Routes
