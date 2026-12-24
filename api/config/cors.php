<?php

use Laravel\Sanctum\Sanctum;

return [

    /*
     | Paths that receive CORS headers.
     | 'sanctum/csrf-cookie' must be here so the SPA can fetch the CSRF token cross-origin.
     */
    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    /*
     | Set SANCTUM_STATEFUL_DOMAINS in .env to your SPA origin (scheme + domain + port).
     | Never use '*' with supports_credentials — browsers block it.
     */
    'allowed_origins' => [
        'http://127.0.0.1',
        env('FRONTEND_URL', 'http://localhost'),
    ],

    /*
     | If you serve the SPA from a non-standard port (e.g. Vite on :5173) or a LAN
     | IP, list those full origins above, or match a range with a pattern here, e.g.
     |   '#^http://192\.168\.88\.\d+(:\d+)?$#'
     | CORS_ALLOWED_ORIGINS_PATTERN adds one: start.sh sets it for its local apps (the web app and the phone's screens
     | each on their own port). Never set it on a server.
     */
    'allowed_origins_patterns' => array_values(array_filter([env('CORS_ALLOWED_ORIGINS_PATTERN')])),

    'allowed_headers' => [
        'Content-Type', 'x-nativephp-req-id', 'X-Requested-With', 'X-XSRF-TOKEN', 'Accept',
        // The phone app's API client sends a bearer token plus cache-busting
        // headers on every request. Without these, the preflight OPTIONS
        // request is rejected and the browser blocks the real request
        // before it ever reaches Laravel -- confirmed live via logcat
        // (every phone app list call failed with ERR_NETWORK, requesting
        // exactly these four headers in access-control-request-headers,
        // while laravel.log stayed completely empty).
        'Authorization', 'Cache-Control', 'Expires', 'Pragma',
        // The location switcher's selection (see FRONTEND src/lib/apiClient.ts). A browser on a
        // different origin than the API (the dev servers, any split deployment) preflights it,
        // and a header missing from this list fails the WHOLE request, not just the header.
        'X-Location-Id',
        // The organization every staff call names; the end-to-end tests run the web app and the API on two origins.
        'X-Organization',
        // The respondent's tab id travels on every public call.
        'X-Tab-Id',
        // The phone app names each request, so its log and the server's can be matched.
        'X-Request-ID',
    ],

    // the SPA reads a server export's file name (fetch + blob; the API takes bearer tokens, not links).
    'exposed_headers' => ['Content-Disposition', 'X-Request-ID'],

    'max_age' => 0,

    /*
     | Must be true for the browser to send session cookies and for Axios
     | to forward the XSRF-TOKEN cookie as the X-XSRF-TOKEN header.
     */
    'supports_credentials' => true,

];
