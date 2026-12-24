<?php

use App\Http\Controllers\ShareFileController;
use App\Http\Controllers\SignInBrowserController;
use Illuminate\Support\Facades\Route;

// the file viewer hands a record's photo or PDF to Android's share list through the app's own server (not the Bootbox API).
Route::post('/app/share-file', ShareFileController::class);
// a sign-in method (Google) opens in the system's sign-in browser and comes back on the app's deep link
Route::post('/app/sign-in', SignInBrowserController::class);

/*
 * every path returns the phone interface (ui, built by scripts/build-web.sh into public/spa: its
 * index.html here, its assets served as files under /spa/assets); Vue's router takes it from there.
 */
Route::get('/{any?}', function () {
    $index = public_path('spa/index.html');
    if (! is_file($index)) {
        return response('The phone build is missing: run scripts/build-web.sh.', 503)->header('Content-Type', 'text/plain; charset=UTF-8');
    }

    return response(file_get_contents($index))->header('Content-Type', 'text/html; charset=UTF-8')->header('Cache-Control', 'no-cache');
})->where('any', '^(?!api/).*'); // /api/local/* is the phone's data (routes/api.php)
