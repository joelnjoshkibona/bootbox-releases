<?php

namespace Tests\Support\ProductRoleDoubles;

use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Platform\Modules\ModuleRegistry;

/**
 * Adds a temporary product module to the module registry for a test (a module declaring its own main role), and
 * takes it away again. Not a real module: nothing is written under app/Modules (a module whose seeder a test runs keeps
 * it under tests/Support).
 */
class ProductModules extends ModuleRegistry
{
    /** A product module entry as the registry holds one, with $manifest merged in. */
    public static function entry(string $key, array $manifest, ?string $path = null): array
    {
        $namespace = $path === null ? 'App\\Modules\\Custom\\'.$key : 'Tests\\'.str_replace('/', '\\', substr($path, strlen('tests/')));

        return [
            'key' => $key, 'tier' => 'Custom', 'group' => null, 'enabled' => true, 'description' => '',
            'namespace' => $namespace, 'path' => $path ?? 'app/Modules/Custom/'.$key, 'dir' => $path === null ? app_path('Modules/Custom/'.$key) : base_path($path),
            'type' => 'Custom', 'manifest' => ['key' => $key, 'tier' => 'Custom'] + $manifest,
        ];
    }

    /** $path: a folder under tests/ holding the module's own code (its Seeders/{Key}Seeder.php, run by a seed like a real module's) */
    public static function add(string $key, array $manifest, ?string $path = null): void
    {
        self::all();
        static::$all[$key] = self::entry($key, $manifest, $path);
        MainRoles::forget();
    }

    /** Every main role is offered, whatever the product's own modules choose */
    public static function withoutRoleChoices(): void
    {
        foreach (array_keys(self::all()) as $key) {
            unset(static::$all[$key]['manifest']['role_choices']);
        }
        MainRoles::forget();
    }

    public static function reset(): void
    {
        self::flush();
        MainRoles::forget();
    }
}
