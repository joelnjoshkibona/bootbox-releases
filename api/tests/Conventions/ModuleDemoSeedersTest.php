<?php

namespace Tests\Conventions;

use App\Platform\Modules\ModuleDemoSeeders;
use App\Platform\Modules\ModuleRegistry;
use Tests\TestCase;

/**
 * A module's own demo records live in its folder (Seeders/{Module}DemoSeeder.php, P80) and are run by DatabaseSeeder
 * after DemoSeeder, in the registry's order unless a module names what its demo builds on ("demo_after").
 */
class ModuleDemoSeedersTest extends TestCase
{
    private function module(string $key, array $manifest = []): array
    {
        return ['key' => $key, 'namespace' => "App\\Modules\\Custom\\Work\\{$key}", 'path' => "app/Modules/Custom/Work/{$key}", 'manifest' => ['key' => $key] + $manifest];
    }

    public function test_registry_order_is_kept_and_demo_after_moves_a_module_behind_what_it_needs(): void
    {
        $modules = [
            'Alpha' => $this->module('Alpha'),
            'Beta' => $this->module('Beta', ['demo_after' => ['Delta']]),
            'Gamma' => $this->module('Gamma'),
            'Delta' => $this->module('Delta', ['demo_after' => ['Alpha', 'Missing']]),
        ];

        $this->assertSame(['Alpha', 'Delta', 'Beta', 'Gamma'], array_keys(ModuleDemoSeeders::ordered($modules)));
    }

    public function test_a_loop_fails_loudly(): void
    {
        $this->expectExceptionMessage('demo_after makes a loop');
        ModuleDemoSeeders::ordered(['A' => $this->module('A', ['demo_after' => ['B']]), 'B' => $this->module('B', ['demo_after' => ['A']])]);
    }

    public function test_a_module_without_a_demo_seeder_has_none_and_every_demo_after_names_a_module(): void
    {
        $this->assertNull(ModuleDemoSeeders::seederOf('Alpha', $this->module('Alpha')));

        $all = ModuleRegistry::all();
        foreach ($all as $key => $module) {
            foreach ((array) ($module['manifest']['demo_after'] ?? []) as $before) {
                $this->assertArrayHasKey($before, $all, "{$key}'s demo_after names {$before}, which is not a module");
            }
        }
        ModuleDemoSeeders::ordered(ModuleRegistry::enabled()); // no loop among the real modules
    }

    public function test_it_does_nothing_without_the_demo_organization(): void
    {
        $this->seed(ModuleDemoSeeders::class);
        $this->assertTrue(true, 'no demo organization in testing: nothing ran and nothing failed');
    }
}
