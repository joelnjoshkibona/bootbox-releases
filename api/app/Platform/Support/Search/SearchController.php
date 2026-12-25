<?php

namespace App\Platform\Support\Search;

use App\Platform\Support\Helpers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

class SearchController
{
    public function search(Request $request)
    {
        $result = Helpers::success(
            app(GlobalSearchService::class)->execute($request->query()),
            __('messages.retrieved', ['resource' => __('Search results')])
        );

        return response()->json($result, $result['code']);
    }

    /** GET /search/groups: what this user can search, for the line under an empty search. */
    public function groups()
    {
        $result = Helpers::success(app(GlobalSearchService::class)->groups(), __('messages.retrieved', ['resource' => __('Search results')]));

        return response()->json($result, $result['code']);
    }

    public static function registerRoutes(): void
    {
        Route::middleware(['auth:sanctum', 'throttle:60,1,search'])->get('/search', [self::class, 'search']);
        Route::middleware(['auth:sanctum'])->get('/search/groups', [self::class, 'groups']);
    }
}
