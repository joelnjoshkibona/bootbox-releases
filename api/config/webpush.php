<?php

return [
    /*
     * VAPID keys for Web Push authentication.
     * Generate a key pair via:
     *   php artisan tinker
     *   >>> \Minishlink\WebPush\VAPID::createVapidKeys()
     *
     * Set VAPID_PUBLIC_KEY and VAPID_PRIVATE_KEY in your .env.
     * The public key must also be set as VITE_VAPID_PUBLIC_KEY in the frontend .env.
     */
    'vapid_public_key' => env('VAPID_PUBLIC_KEY'),
    'vapid_private_key' => env('VAPID_PRIVATE_KEY'),
];
