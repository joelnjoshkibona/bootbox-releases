<?php

return [
    /*
     * where this app's data lives. connected: the API (the phone keeps nothing); phone: here, with no server;
     * sync: here, with a queue of changes sent to the API when there is signal. The same value is baked into the
     * interface (VITE_DATA_MODE) by scripts/build-web.sh.
     */
    'mode' => env('APP_DATA_MODE', 'connected'),

    // the Bootbox API the app talks to (its build has it too): a sign-in method opens its address in the system browser
    'api_url' => env('BOOTBOX_API_URL', ''),

    /*
     * recording where the user goes, kept on this phone as a trail shown on a map. Off unless the product
     * switches it on: APP_LOCATION_TRAIL=true here (scripts/build-web.sh bakes it into the interface as VITE_LOCATION_TRAIL)
     * AND the location plugin in the app (blutrixx/nativephp-geo-location and its provider in composer.product.json,
     * `python3 tools/new-product/new_product.py --add-plugin product.json geo-location`). Only an app that records should carry the plugin: it declares background
     * location, which Google Play asks about.
     */
    'location_trail' => [
        'enabled' => (bool) env('APP_LOCATION_TRAIL', false),
        // a fix is written when the phone moved this far and at least this long passed (the plugin's own filters)
        'interval_seconds' => (int) env('APP_LOCATION_INTERVAL_SECONDS', 60),
        'min_distance_meters' => (int) env('APP_LOCATION_MIN_DISTANCE_METERS', 25),
        // a fix less precise than this is not kept
        'max_accuracy_meters' => (int) env('APP_LOCATION_MAX_ACCURACY_METERS', 150),
        // a stop: the user stayed within this distance for at least this long
        'stop_radius_meters' => (int) env('APP_LOCATION_STOP_RADIUS_METERS', 100),
        'stop_minutes' => (int) env('APP_LOCATION_STOP_MINUTES', 5),
    ],
];
