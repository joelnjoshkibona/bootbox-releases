<?php

// The example product's own settings, from the API's .env, read as config('scenarios.…').
return [
    // the chat app's gateway the chat channel posts to
    'chat_gateway_url' => env('CHAT_GATEWAY_URL', ''),
    // the organization's identity service: its address and the secret it signs emails with
    'example_id_url' => env('EXAMPLE_ID_URL', ''),
    'example_id_secret' => env('EXAMPLE_ID_SECRET', ''),
];
