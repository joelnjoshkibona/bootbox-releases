<?php

namespace App\Platform\Modules;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * A module's own demo records (local only): a module may ship Seeders/{Module}DemoSeeder.php, which DatabaseSeeder runs
 * after DemoSeeder, inside the demo organization. They run in the registry's order (Kernel, Core, Custom, then by
 * path); a module whose demo needs another module's demo records says so in its module.json ("demo_after": ["Key"]).
 * A demo seeder returns early when its records are already there, so seeding twice adds nothing.
 */
class ModuleDemoSeeders extends Seeder
{
    public function run(): void
    {
        $organization = Organizations::query()->where('slug', DemoSeeder::ORGANIZATION)->first();
        if (! $organization) {
            return;
        }
        foreach (self::ordered(ModuleRegistry::enabled()) as $key => $module) {
            $class = self::seederOf($key, $module);
            if ($class !== null) {
                CurrentOrganization::instance()->run($organization, fn () => $this->call($class));
            }
        }
    }

    /** The module's demo seeder class, when it ships one. */
    public static function seederOf(string $key, array $module): ?string
    {
        $class = "{$module['namespace']}\\Seeders\\{$key}DemoSeeder";

        return file_exists(base_path("{$module['path']}/Seeders/{$key}DemoSeeder.php")) && class_exists($class) ? $class : null;
    }

    /**
     * The modules in registry order, each moved after the modules its "demo_after" names (a stable topological order).
     *
     * @param  array<string, array>  $modules
     * @return array<string, array>
     */
    public static function ordered(array $modules): array
    {
        $out = [];
        $visiting = [];
        $visit = function (string $key) use (&$visit, &$out, &$visiting, $modules) {
            if (isset($out[$key]) || ! isset($modules[$key])) {
                return;
            }
            if (isset($visiting[$key])) {
                throw new RuntimeException("demo_after makes a loop through {$key}");
            }
            $visiting[$key] = true;
            foreach ((array) ($modules[$key]['manifest']['demo_after'] ?? []) as $before) {
                $visit((string) $before);
            }
            unset($visiting[$key]);
            $out[$key] = $modules[$key];
        };
        foreach (array_keys($modules) as $key) {
            $visit($key);
        }

        return $out;
    }
}
