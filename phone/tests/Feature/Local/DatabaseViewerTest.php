<?php

namespace Tests\Feature\Local;

use App\Providers\AppServiceProvider;
use App\Providers\NativeServiceProvider;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * the database viewer is for debug builds only. A release build (APP_DEBUG=false) has no route for it, does not
 * compile its plugin, does not bundle its code, and release.sh refuses a debug build.
 */
class DatabaseViewerTest extends TestCase
{
    private function startRoute(): bool
    {
        Route::getRoutes()->refreshNameLookups();

        return collect(Route::getRoutes()->getRoutes())->contains(fn ($r) => $r->uri() === 'api/local/debug/database-viewer/start');
    }

    public function test_in_a_debug_build_the_app_starts_it_and_shows_a_code(): void
    {
        config(['app.debug' => true]);
        AppServiceProvider::registerDebugRoutes();
        $this->assertTrue($this->startRoute());

        $answer = $this->postJson('/api/local/debug/database-viewer/start')->assertOk()->json('data');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $answer['code']);
        $this->assertSame([8765, 'adb forward tcp:8765 tcp:8765', false], [$answer['port'], $answer['adb'], $answer['running']]);
        $this->assertContains('Bootbox\\DevServer\\DevServerServiceProvider', app(NativeServiceProvider::class, ['app' => $this->app])->plugins());
    }

    public function test_a_release_build_has_neither_the_route_nor_the_plugin(): void
    {
        config(['app.debug' => false]);
        $this->postJson('/api/local/debug/database-viewer/start')->assertNotFound();
        $this->assertNotContains('Bootbox\\DevServer\\DevServerServiceProvider', app(NativeServiceProvider::class, ['app' => $this->app])->plugins());
    }

    public function test_a_release_bundle_leaves_the_viewer_out(): void
    {
        $excluded = fn (string $debug) => (function () use ($debug) {
            $before = getenv('APP_DEBUG');
            putenv("APP_DEBUG={$debug}");
            $_ENV['APP_DEBUG'] = $_SERVER['APP_DEBUG'] = $debug;
            try {
                return (require base_path('config/nativephp.php'))['cleanup_exclude_files'];
            } finally {
                putenv($before === false ? 'APP_DEBUG' : "APP_DEBUG={$before}");
                unset($_ENV['APP_DEBUG'], $_SERVER['APP_DEBUG']);
            }
        })();
        foreach (['app/Local/Debug', 'vendor/bootbox/devserver'] as $path) {
            $this->assertContains($path, $excluded('false'));
            $this->assertNotContains($path, $excluded('true'));
        }
        // Its source stays: a debug build (native:run) installs require-dev in the bundle, and composer needs the path.
        $this->assertNotContains('packages/devserver', $excluded('false'));
    }

    public function test_release_refuses_a_debug_build(): void
    {
        $env = tempnam(sys_get_temp_dir(), 'env');
        foreach (['APP_DEBUG=true' => 1, 'APP_DEBUG="TRUE"' => 1, 'APP_DEBUG=false' => 0] as $line => $exit) {
            file_put_contents($env, "APP_NAME=Bootbox\n{$line}\n");
            exec('bash '.escapeshellarg(base_path('scripts/assert-release-safe.sh')).' '.escapeshellarg($env).' 2>&1', $out, $code);
            $this->assertSame($exit, $code, $line);
        }
        unlink($env);
        $this->assertStringContainsString('assert-release-safe.sh', (string) file_get_contents(base_path('scripts/release.sh')));
    }
}
