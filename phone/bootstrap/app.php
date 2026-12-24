<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // The web view has no session token to send: the app's own server is reachable only from the app.
        // app/*: the interface's own calls (sharing a file, opening a sign-in method in the system's browser);
        // device/*: the interface calls the device-utils plugin's routes (permissions, the scanner, the camera)
        $middleware->validateCsrfTokens(except: ['app/share-file', 'app/sign-in', 'device/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
