<?php

namespace Tests\Conventions;

use App\Platform\Modules\ModuleRegistry;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * P80–P82: every module is a folder with a module.json, found by the loader; nothing about a module is listed anywhere
 * else. These tests hold the rules so a mistake fails here, not quietly in production.
 */
class ModulesLoadThemselvesTest extends TestCase
{
    public function test_every_manifest_is_valid_and_named_after_its_folder(): void
    {
        $modules = ModuleRegistry::all();
        $this->assertGreaterThan(30, count($modules), 'the loader finds the kernel and core modules');

        foreach ($modules as $key => $module) {
            $this->assertSame($key, basename($module['dir']));
            $this->assertContains($module['tier'], ModuleRegistry::TIERS, $key);
            $this->assertMatchesRegularExpression('#^app/Modules/'.$module['tier'].'/[A-Z]\w+/'.$key.'$#', $module['path'], "{$key} sits at app/Modules/{Tier}/{Group}/{Module}");
            $this->assertSame(explode('/', $module['path'])[3], $module['group'], "{$key}'s group is its parent folder");
            $this->assertNotSame('', $module['description'], "{$key} says what it is");
        }
    }

    public function test_each_module_brings_its_own_routes_migrations_and_seeder(): void
    {
        $migrationPaths = app('migrator')->paths();
        foreach (ModuleRegistry::enabled() as $key => $module) {
            if (is_dir($module['dir'].'/Migrations')) {
                $this->assertContains($module['dir'].'/Migrations', $migrationPaths, "{$key}'s migrations are loaded");
            }
            if (is_dir($module['dir'].'/Seeders') && ! file_exists($module['dir']."/Seeders/{$key}Seeder.php")) {
                $this->fail("{$key} has a Seeders folder but no {$key}Seeder.php, so the system seed would skip it");
            }
        }

        $uris = collect(Route::getRoutes()->getRoutes())->map->uri()->all();
        $expected = ['api/auth/login' => 'Auth', 'api/view-as/current' => 'ViewAs', 'api/organizations/mine' => 'Organizations', 'api/users/list' => 'Users', 'api/roles/list' => 'Roles', 'api/locations/list' => 'Locations', 'api/requests/list' => 'Requests'];
        foreach (array_filter($expected, fn ($key) => ModuleRegistry::isEnabled($key)) as $uri => $key) {
            $this->assertContains($uri, $uris, "{$key} brings its routes");
        }
    }

    public function test_there_is_no_central_registry(): void
    {
        $this->assertSame([], File::glob(app_path('Platform/*registry*.json')));
        $this->assertSame([], File::glob(app_path('Platform/**/*registry*.json')));
        $this->assertDirectoryDoesNotExist(app_path('Project'));
    }

    /**
     * Runs $check with the loader reading an app folder that holds only these manifests (path under Modules/ => its
     * JSON), never the real app/Modules: another test running beside this one keeps seeing the real modules.
     */
    private function withModules(array $manifests, callable $check): void
    {
        $app = sys_get_temp_dir().'/bootbox-modules-'.uniqid();
        $real = app_path();
        foreach ($manifests as $path => $json) {
            File::ensureDirectoryExists("{$app}/Modules/{$path}");
            File::put("{$app}/Modules/{$path}/module.json", json_encode($json));
        }
        $this->app->useAppPath($app);
        ModuleRegistry::flush();
        try {
            $check();
        } finally {
            $this->app->useAppPath($real);
            File::deleteDirectory($app);
            ModuleRegistry::flush();
        }
    }

    public function test_a_repeated_key_fails_loudly(): void
    {
        $this->withModules([
            'Kernel/Access/Users' => ['key' => 'Users', 'tier' => 'Kernel', 'group' => 'Access', 'description' => 'Users'],
            'Custom/Probe/Users' => ['key' => 'Users', 'tier' => 'Custom', 'group' => 'Probe', 'description' => 'a second Users'],
        ], function () {
            try {
                ModuleRegistry::all();
                $this->fail('a second module with the key Users was accepted');
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString('Module key Users is used twice', $e->getMessage());
            }
        });
    }

    public function test_a_switched_off_module_is_left_out(): void
    {
        $this->withModules([
            'Custom/Probe/Gadgets' => ['key' => 'Gadgets', 'tier' => 'Custom', 'group' => 'Probe', 'enabled' => false, 'description' => 'off'],
        ], function () {
            $this->assertArrayHasKey('Gadgets', ModuleRegistry::all());
            $this->assertArrayNotHasKey('Gadgets', ModuleRegistry::enabled());
            $this->assertFalse(ModuleRegistry::isEnabled('Gadgets'));
        });
    }
}
