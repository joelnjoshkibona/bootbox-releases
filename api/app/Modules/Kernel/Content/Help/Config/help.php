<?php

return [
    // The built user guide: resources/help/help.json, made by tools/help/build.js from docs/help/articles. In the
    // api itself, so the api deployed or used alone serves it.
    'file' => env('HELP_FILE', resource_path('help/help.json')),
    // Its marked pictures (desktop and phone, each light and dark), served to signed-in users by GET /help/shots/{file}.
    'shots' => env('HELP_SHOTS', resource_path('help/shots')),
];
