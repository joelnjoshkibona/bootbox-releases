<?php

namespace Tests\Conventions;

use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * Imports go one way: Kernel and the platform never name a Core or Custom module, and Core never names a Custom one.
 * A lower tier reaches a higher one only through what that module declares (module.json), the events it listens to,
 * and the contracts it binds, so a Core feature can be switched off, removed or replaced without Kernel noticing.
 */
class ImportsGoOneWayTest extends TestCase
{
    /** Where nothing of Core or Custom may be named: Kernel, the platform and the app's own wiring. */
    private const BELOW_CORE = ['app/Modules/Kernel', 'app/Platform', 'app/Http', 'app/Providers', 'app/Console', 'bootstrap', 'routes', 'config', 'database'];

    public function test_kernel_and_the_platform_never_name_a_core_or_custom_module(): void
    {
        $this->assertSame([], $this->naming(self::BELOW_CORE, 'Core|Custom'));
    }

    public function test_core_never_names_a_custom_module(): void
    {
        $this->assertSame([], $this->naming(['app/Modules/Core'], 'Custom'));
    }

    public function test_it_finds_a_name_that_breaks_the_rule(): void
    {
        $this->assertSame(1, preg_match($this->pattern('Core|Custom'), "use App\\Modules\\Core\\Places\\Wards\\WardsModel;\n"));
        $this->assertSame(1, preg_match($this->pattern('Core|Custom'), 'return \\App\\Modules\\Custom\\Work\\Tasks\\TasksModel::query();'));
        $this->assertSame(0, preg_match($this->pattern('Core|Custom'), "'App\\\\Modules\\\\Core\\\\Access\\\\ViewAs',  // a stored class name, in a migration"));
    }

    /** @return list<string> "file:line: the name", for every PHP line in $dirs that names a module of $tiers */
    private function naming(array $dirs, string $tiers): array
    {
        $found = [];
        $paths = array_values(array_filter(array_map('base_path', $dirs), 'is_dir'));
        foreach (Finder::create()->files()->name('*.php')->in($paths) as $file) {
            foreach (file($file->getPathname()) as $i => $line) {
                if (preg_match($this->pattern($tiers), $line, $m)) {
                    $found[] = str_replace(base_path().'/', '', $file->getPathname()).':'.($i + 1).': '.$m[0];
                }
            }
        }

        return $found;
    }

    /** A class name in code (one backslash between its parts); a stored name in a string doubles them and is not code. */
    private function pattern(string $tiers): string
    {
        return '/(?<![\\\\\w])\\\\?App\\\\Modules\\\\(?:'.$tiers.')\\\\[A-Za-z_\\\\]+(?<!\\\\)/';
    }
}
