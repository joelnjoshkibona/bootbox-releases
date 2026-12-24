<?php

namespace App\Providers;

use App\Local\PendingMigrations;
use App\Local\Trail\GeoLocationSource;
use App\Local\Trail\LocationSource;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * A product's own providers (its plugin's data, a connection of its own), named in its config/product.php under
     * `providers`, which Bootbox does not ship: the product adds that file, never edits this one.
     */
    public function register(): void
    {
        // the trail's location recording (the plugin when the product installed it; NOT_INSTALLED otherwise)
        $this->app->bind(LocationSource::class, GeoLocationSource::class);
        foreach ((array) config('product.providers', []) as $provider) {
            $this->app->register($provider);
        }
    }

    public function boot(): void
    {
        self::ensureStorageFolders();
        self::registerDebugRoutes();
        if (! $this->app->runningInConsole()) {
            $this->app->booted(fn () => PendingMigrations::runOnce());
        }
    }

    /**
     * NativePHP leaves storage/framework/sessions (and the caches) out of the bundle, so a fresh install has no such
     * folders and the first file session or cache write fails with a 500. The app makes them itself.
     */
    public static function ensureStorageFolders(): void
    {
        foreach (['framework/sessions', 'framework/cache/data', 'framework/views', 'app/backups', 'logs'] as $dir) {
            $path = storage_path($dir);
            if (! is_dir($path)) {
                @mkdir($path, 0775, true);
            }
        }
    }

    /**
     * the database viewer's routes exist only in a debug build (APP_DEBUG=true). A release bundle leaves the folder
     * out (config/nativephp.php), and release.sh refuses a debug release.
     */
    public static function registerDebugRoutes(): void
    {
        $routes = app_path('Local/Debug/routes.php');
        if (config('app.debug') === true && is_file($routes)) {
            Route::group([], $routes);
        }
    }
}
