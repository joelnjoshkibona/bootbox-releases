<?php

namespace App\Platform\Modules;

use RuntimeException;

/**
 * every module is a folder under app/Modules/{Tier}/{Group}/{Module} with a module.json.
 * There is no central registry file: this class finds the manifests by glob, once per process.
 *
 * A manifest's key is its folder's name; a repeated key fails loudly. A module with
 * "enabled": false is left out of everything (routes, migrations, seeders, search, pickers, Trash);
 * its tables stay.
 *
 * Each entry: key, tier, group, enabled, description, namespace, path (relative to the app root),
 * dir (absolute), manifest (the whole module.json).
 */
class ModuleRegistry
{
    public const TIERS = ['Kernel', 'Core', 'Custom'];

    /** @var array<string, array>|null every module, enabled or not */
    protected static ?array $all = null;

    /** @var array{0: array, 1: array, 2: array<string, array>}|null the enabled modules, with the modules and switches they were read from */
    protected static ?array $enabled = null;

    /**
     * @return array<string, array> the enabled modules, Kernel first, then Core, then Custom: "enabled" is not false in
     *                              module.json and, for an optional module, its "switch" is on in config/modules.php
     */
    public static function enabled(): array
    {
        // asked thousands of times in a request (every action of every module): read once, and again when the modules or a
        // switch are others
        $all = self::all();
        $switches = (array) config('modules.switches');
        if (self::$enabled === null || self::$enabled[0] !== $all || self::$enabled[1] !== $switches) {
            self::$enabled = [$all, $switches, array_filter($all, fn (array $m) => $m['enabled'] && self::switchedOn($m))];
        }

        return self::$enabled[2];
    }

    /** An optional module ("switch" in module.json) follows config('modules.switches.{switch}'); others are always on. */
    public static function switchedOn(array $module): bool
    {
        $switch = $module['manifest']['switch'] ?? null;

        return $switch === null || (bool) config("modules.switches.{$switch}", false);
    }

    /** @return array<string, array> every module found, including switched-off ones */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }

        $root = app_path('Modules');
        $found = [];
        foreach (self::manifests($root) as $file) {
            $dir = dirname($file);
            $key = basename($dir);
            $json = json_decode((string) file_get_contents($file), true);
            if (! is_array($json)) {
                throw new RuntimeException("Module manifest is not valid JSON: {$file}");
            }
            if (($json['key'] ?? null) !== $key) {
                throw new RuntimeException("Module manifest key must be its folder name ({$key}): {$file}");
            }
            if (isset($found[$key])) {
                throw new RuntimeException("Module key {$key} is used twice: {$found[$key]['path']} and ".self::relative($dir));
            }
            $rel = substr($dir, strlen($root) + 1);
            $tier = explode('/', $rel)[0];
            if (! in_array($tier, self::TIERS, true) || ($json['tier'] ?? null) !== $tier) {
                throw new RuntimeException("Module {$key} must sit under app/Modules/{Kernel,Core,Custom} and say so in its tier");
            }
            $found[$key] = [
                'key' => $key,
                'tier' => $tier,
                'group' => $json['group'] ?? null,
                'enabled' => (bool) ($json['enabled'] ?? true),
                'description' => $json['description'] ?? '',
                'namespace' => 'App\\Modules\\'.str_replace('/', '\\', $rel),
                'path' => self::relative($dir),
                'dir' => $dir,
                'type' => $tier,
                'manifest' => $json,
            ];
        }

        uasort($found, fn ($a, $b) => [array_search($a['tier'], self::TIERS, true), $a['path']] <=> [array_search($b['tier'], self::TIERS, true), $b['path']]);

        return self::$all = $found;
    }

    public static function get(string $key): ?array
    {
        return self::enabled()[$key] ?? null;
    }

    public static function isEnabled(string $key): bool
    {
        return self::get($key) !== null;
    }

    /** Forget what was found (tests that add or switch off a module). */
    public static function flush(): void
    {
        self::$all = self::$enabled = null;
    }

    /** @return list<string> */
    protected static function manifests(string $root): array
    {
        if (! is_dir($root)) {
            return [];
        }
        $out = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if ($file->getFilename() === 'module.json') {
                $out[] = $file->getPathname();
            }
        }
        sort($out);

        return $out;
    }

    protected static function relative(string $dir): string
    {
        return ltrim(substr($dir, strlen(base_path())), '/');
    }
}
