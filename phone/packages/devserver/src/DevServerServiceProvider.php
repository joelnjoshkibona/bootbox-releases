<?php

namespace Bootbox\DevServer;

use Illuminate\Support\ServiceProvider;

/**
 * No PHP of its own: the viewer is Kotlin (resources/android), started by the app's debug-only route
 * (app/Local/Debug). It is compiled into the app only when NativeServiceProvider lists it, which it does only in debug.
 */
class DevServerServiceProvider extends ServiceProvider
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
