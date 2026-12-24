<?php

namespace Tests\Support\ProductRoleDoubles;

use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Platform\Modules\ModuleRegistry;

/**
 * Adds a temporary product module to the module registry for a test (a module declaring its own main role), and
 * takes it away again. Not a real module: nothing is written under app/Modules.
 */
class ProductModules extends ModuleRegistry
{
    /** A product module entry as the registry holds one, with $manifest merged in. */
    public static function entry(string $key, array $manifest): array
    {
        return [
            'key' => $key, 'tier' => 'Custom', 'group' => null, 'enabled' => true, 'description' => '',
            'namespace' => 'App\\Modules\\Custom\\'.$key, 'path' => 'app/Modules/Custom/'.$key, 'dir' => app_path('Modules/Custom/'.$key),
            'type' => 'Custom', 'manifest' => ['key' => $key, 'tier' => 'Custom'] + $manifest,
        ];
    }

    public static function add(string $key, array $manifest): void
    {
        self::all();
        static::$all[$key] = self::entry($key, $manifest);
        MainRoles::forget();
    }

    public static function reset(): void
    {
        self::flush();
        MainRoles::forget();
    }
}
