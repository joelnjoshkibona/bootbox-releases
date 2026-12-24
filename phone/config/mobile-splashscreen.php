<?php

/*
 * the phone's start (phone/packages/splashscreen). One animation in three parts (entry, loop, exit), drawn from
 * the product's mark and default accent by npm run brand (scripts/brand.mjs) into resources/animations/ (light and dark), on the
 * curtain's color, so its last frame is the one SplashOpen opens. The colors below are the brand tool's; the
 * rest may be changed in phone/.env.
 */
// the start's curtain colors, from the product's brand/ (npm run brand writes brand/splash.json); Bootbox's blue without it
$splash = is_file(base_path('brand/splash.json')) ? json_decode((string) file_get_contents(base_path('brand/splash.json')), true) : null;
$curtain = ['light' => $splash['light'] ?? '#5090F7', 'dark' => $splash['dark'] ?? '#0E1D34'];

return [
    'enabled' => (bool) env('MOBILE_SPLASHSCREEN_ENABLED', true),
    'content' => 'animation',
    'animation' => [
        'path' => env('MOBILE_SPLASHSCREEN_ANIMATION_PATH', 'resources/animations/splash.lottie'),
        'loop' => true, // a three-part animation loops its loop part only; another plays whole, repeated until ready
        'size' => 1.0, // the screen's width: the scene is drawn in its units (scripts/splash-lottie.mjs)
        'position' => 'center',
    ],
    'text' => ['message' => '', 'color' => '#FFFFFF', 'size' => 32, 'weight' => 'bold'],
    'launch_color' => env('MOBILE_SPLASHSCREEN_LAUNCH_COLOR', $curtain['light']), // the system's own first frame: no white flash
    'background' => [
        'type' => 'color',
        'color' => $curtain['light'],
        'gradient' => ['colors' => [$curtain['light'], $curtain['light']], 'direction' => 'vertical'],
    ],
    'icon' => ['show' => false, 'size' => 0.2, 'position' => 'bottom', 'corner_radius' => 0.22],
    'timing' => ['delay_before' => 0, 'fade_in' => 0, 'delay_after' => 0], // the animation has its own entry
    'events' => ['on_complete' => true, 'on_loop' => false],
    // the loop runs until the web app says it is ready (App.vue sets it once its first page is in), not only until its
    // page has loaded: a sign-in check after the load would otherwise show a still splash (never more than 6 s more)
    'wait_for_app' => 'window.__appReady === true',
    'transition_out' => ['type' => 'none', 'duration' => 0, 'origin' => 'center'], // the exit is the animation's own
    'progress_bar' => ['enabled' => false, 'color' => '#FFFFFF', 'direction' => 'ltr'],
    'theme' => [
        'mode' => 'auto', // the phone's appearance
        'dark' => [
            'animation_path' => env('MOBILE_SPLASHSCREEN_DARK_ANIMATION_PATH', 'resources/animations/splash-dark.lottie'),
            'background' => [
                'type' => 'color',
                'color' => $curtain['dark'],
                'gradient' => ['colors' => [$curtain['dark'], $curtain['dark']], 'direction' => 'vertical'],
            ],
        ],
    ],
    'schedule_path' => null,
];
