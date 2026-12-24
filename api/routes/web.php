<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * Every path but /api returns the web build (public/index.html, copied there by deploy.sh). Without a build, as on
 * a development machine where the web app runs on Vite, the path is sent to FRONTEND_URL instead of a blank page; a
 * production server without a build says so. A headless api (the product has no web app) answers 404 there.
 */
Route::get('{any}', function (Request $request) {
    if (config('app.headless')) {
        return response()->json(['status' => false, 'message' => 'Not found: this server answers under /api only.'], 404);
    }
    if (is_file(public_path('index.html'))) {
        return view('spa');
    }

    $front = rtrim((string) config('app.frontend_url'), '/');
    if ($front !== '' && $front !== rtrim((string) config('app.url'), '/') && ! app()->environment('production')) {
        $query = $request->getQueryString();

        return redirect()->away($front.'/'.ltrim($request->path() === '/' ? '' : $request->path(), '/').($query ? '?'.$query : ''));
    }

    return response('Bootbox: the web app is not built on this server. deploy.sh copies it into public/.', 503)
        ->header('Content-Type', 'text/plain; charset=utf-8');
})->where('any', '^(?!api).*$');
