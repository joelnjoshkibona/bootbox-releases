<?php

namespace App\Providers;

use Blutrixx\Alarms\AlarmsServiceProvider;
use Blutrixx\DeviceUtils\DeviceUtilsServiceProvider;
use Blutrixx\MobileUpdater\MobileUpdaterServiceProvider;
use Blutrixx\Push\PushServiceProvider;
use Blutrixx\ShareFile\ShareFileServiceProvider;
use Bootbox\Biometric\BiometricServiceProvider;
use Illuminate\Support\ServiceProvider;
use Native\Mobile\Providers\BrowserServiceProvider;
use S2BR\MobileSplashscreen\MobileSplashscreenServiceProvider;

class NativeServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        //
    }

    /**
     * The NativePHP plugins to enable.
     *
     * Only plugins listed here will be compiled into your native builds.
     * This is a security measure to prevent transitive dependencies from
     * automatically registering plugins without your explicit consent.
     *
     * @return array<int, class-string<ServiceProvider>>
     */
    public function plugins(): array
    {
        return [
            ShareFileServiceProvider::class,
            BrowserServiceProvider::class, // a sign-in method (Google) opens in the system's sign-in browser (nativephp/mobile-browser)
            ...(self::hasPushConfig() ? [PushServiceProvider::class] : []), // phone push, once phone/google-services.json is there
            MobileUpdaterServiceProvider::class,
            BiometricServiceProvider::class, // the fingerprint for the app lock
            AlarmsServiceProvider::class, // B5: reminders that fire with the app closed (blutrixx/nativephp-alarms)
            DeviceUtilsServiceProvider::class, // B4: the app log, the screen edges and the keyboard (blutrixx/nativephp-device-utils)
            MobileSplashscreenServiceProvider::class, // the start, one animation in three parts (packages/splashscreen)
            // a product's own plugins, beside their packages in its composer.product.json (Bootbox ships it empty)
            ...self::productPlugins(),
            // the database viewer, compiled in only for a debug build (a release build never contains it)
            ...(self::debugBuild() ? ['Bootbox\\DevServer\\DevServerServiceProvider'] : []),
        ];
    }

    /** Where the product's own packages are; a test points it elsewhere. */
    public static ?string $productFile = null;

    /**
     * The service providers of the product's NativePHP plugins: `extra.native-plugins` in composer.product.json, the
     * file that requires their packages.
     *
     * @return list<string>
     */
    public static function productPlugins(): array
    {
        $file = self::$productFile ?? base_path('composer.product.json');
        $product = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return array_values(array_filter((array) ($product['extra']['native-plugins'] ?? []), 'is_string'));
    }

    /** The Firebase client file of the product's own project: without it the Android build cannot include the push plugin. */
    public static function hasPushConfig(): bool
    {
        return is_file(base_path('google-services.json'));
    }

    /** A debug build: APP_DEBUG=true. scripts/release.sh refuses to release one. */
    public static function debugBuild(): bool
    {
        return config('app.debug') === true;
    }
}
