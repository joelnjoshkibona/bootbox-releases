<?php

namespace Blutrixx\Push;

use Illuminate\Support\ServiceProvider;

/**
 * No PHP of its own: the Bootbox web calls the bridge functions straight from the web view (POST /_native/api/call,
 * web/src/lib/app.ts nativeCall) and registers the token with the Bootbox API itself (POST /device-tokens/register).
 */
class PushServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        //
    }
}
