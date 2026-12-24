<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use App\Providers\NativeServiceProvider;
use Blutrixx\DeviceUtils\DeviceUtilsServiceProvider;
use Illuminate\Support\ServiceProvider;
use Tests\TestCase;

/**
 * A product adds its NativePHP plugins in composer.product.json, beside their packages, and its own providers in
 * config/product.php, never by editing the shell's providers or composer.json.
 */
class ProductHooksTest extends TestCase
{
    protected function tearDown(): void
    {
        NativeServiceProvider::$productFile = null;
        parent::tearDown();
    }

    public function test_bootbox_ships_its_product_file_empty(): void
    {
        // a product (its product.json at the repository's root: the phone app's parent, or the app itself when it is the
        // product's only part) fills it with its own packages and plugins
        if (is_file(base_path('product.json')) || is_file(base_path('../product.json'))) {
            $this->markTestSkipped("A product's own composer.product.json holds its packages and plugins.");
        }
        $this->assertSame([], NativeServiceProvider::productPlugins());
        $composer = json_decode((string) file_get_contents(base_path('composer.json')), true);
        $this->assertSame(['composer.product.json'], $composer['extra']['merge-plugin']['include'], 'composer install merges the product\'s packages');
        $this->assertSame([], json_decode((string) file_get_contents(base_path('composer.product.json')), true)['require']);
    }

    public function test_without_a_product_file_nothing_is_added(): void
    {
        NativeServiceProvider::$productFile = base_path('no-such-file.json');
        $plugins = (new NativeServiceProvider($this->app))->plugins();

        $this->assertNotContains(ProductHooksTestPlugin::class, $plugins);
    }

    public function test_a_products_native_plugins_join_the_shells(): void
    {
        NativeServiceProvider::$productFile = $file = tempnam(sys_get_temp_dir(), 'product');
        file_put_contents($file, json_encode(['require' => ['vendor/plugin' => '^1.0'], 'extra' => ['native-plugins' => [ProductHooksTestPlugin::class]]]));
        $plugins = (new NativeServiceProvider($this->app))->plugins();
        unlink($file);

        $this->assertContains(ProductHooksTestPlugin::class, $plugins);
        // after the shell's own plugins (a debug build's DevServer may follow it)
        $this->assertGreaterThan(array_search(DeviceUtilsServiceProvider::class, $plugins, true), array_search(ProductHooksTestPlugin::class, $plugins, true));
    }

    public function test_a_products_providers_are_registered(): void
    {
        config(['product.providers' => [ProductHooksTestProvider::class]]);
        (new AppServiceProvider($this->app))->register();

        $this->assertNotNull($this->app->getProvider(ProductHooksTestProvider::class));
        $this->assertSame('registered', config('product-hooks-test'));
    }
}

class ProductHooksTestPlugin extends ServiceProvider {}

class ProductHooksTestProvider extends ServiceProvider
{
    public function register(): void
    {
        config(['product-hooks-test' => 'registered']);
    }
}
