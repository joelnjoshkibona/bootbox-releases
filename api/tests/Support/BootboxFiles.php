<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Process;

/**
 * The tracked files that are Bootbox's, for the tests that hold Bootbox's own wording (the glossary, product names,
 * reasons in words). In Bootbox itself that is every tracked file. A product made or migrated by new_product.py keeps
 * the list of its files that are Bootbox's (bootbox-files.txt, beside kit.json): only those are read, so the product's
 * own modules, tests, help and folders are left out wherever they sit, and its lines in a Bootbox file are still read.
 * A product without the list leaves out its own work found from where it sits:
 *  - its modules: the Custom tier of the API, and each web or phone module whose key is a Custom module's;
 *  - a product kept inside this one (a folder below the root with its own product.json): it has its own checks;
 *  - beside the parts, what the product adds: a top-level folder that is not a part, docs/ or tools/, the docs outside
 *    Bootbox's guide and help (docs/bootbox/, docs/help/), and its own README.md and CLAUDE.md.
 * With no list, a product's module that has no API module of the same key (a web or phone module alone) is still read.
 */
final class BootboxFiles
{
    /** A part of a product with more than one sits in its own folder; these are the folders Bootbox makes at the root. */
    private const ROOT_FOLDERS = ['api', 'web', 'phone', 'docs', 'tools'];

    /** A product's list of its files that are Bootbox's, written by new_product.py. */
    public const LIST = 'bootbox-files.txt';

    /** The repository's root: the api's parent in Bootbox, or the api itself when it is a product's only part. */
    public static function root(): string
    {
        return is_file(base_path('kit.json')) ? base_path() : (string) realpath(base_path('..'));
    }

    /**
     * Every tracked file of the repository, or null when there is no git checkout with files yet.
     *
     * @return ?list<string>
     */
    public static function tracked(string $root): ?array
    {
        $files = Process::path($root)->run(['git', 'ls-files', '-z']);
        $paths = array_values(array_filter(explode("\0", $files->output())));

        return $files->successful() && $paths !== [] ? $paths : null;
    }

    /**
     * The tracked files that are Bootbox's (all of them in Bootbox), or null when there is no git checkout with files.
     *
     * @return ?list<string>
     */
    public static function own(string $root): ?array
    {
        $paths = self::tracked($root);

        return $paths === null ? null : self::filter($root, $paths);
    }

    /**
     * @param  list<string>  $paths
     * @return list<string>
     */
    public static function filter(string $root, array $paths): array
    {
        $skip = [];
        // a product kept inside this one
        foreach ($paths as $p) {
            if (str_contains($p, '/') && basename($p) === 'product.json') {
                $skip[] = dirname($p).'/';
            }
        }
        if (is_file($root.'/'.self::LIST)) {
            $listed = array_flip(array_filter(array_map('trim', file($root.'/'.self::LIST) ?: [])));

            return array_values(array_filter($paths, fn (string $p) => isset($listed[$p]) && ! self::under($p, $skip)));
        }
        $skip = [];
        // a product kept inside this one
        foreach ($paths as $p) {
            if (str_contains($p, '/') && basename($p) === 'product.json') {
                $skip[] = dirname($p).'/';
            }
        }

        $api = is_file($root.'/api/artisan') ? 'api/' : (is_file($root.'/artisan') ? '' : null);
        $web = is_dir($root.'/web/src/modules') ? 'web/src/modules/' : (is_dir($root.'/src/modules') ? 'src/modules/' : null);
        $phone = is_dir($root.'/phone/ui/src/modules') ? 'phone/ui/src/modules/' : (is_dir($root.'/ui/src/modules') ? 'ui/src/modules/' : null);

        // the product's modules: the Custom tier, and the web and phone modules that share a Custom module's key
        if ($api !== null) {
            $custom = $api.'app/Modules/Custom/';
            $skip[] = $custom;
            $keys = [];
            foreach ($paths as $p) {
                if (str_starts_with($p, $custom) && basename($p) === 'module.json') {
                    $json = json_decode((string) @file_get_contents($root.'/'.$p), true);
                    $keys[] = is_array($json) && isset($json['key']) ? (string) $json['key'] : basename(dirname($p));
                }
            }
            foreach ([$web, $phone] as $modules) {
                if ($modules === null || $keys === []) {
                    continue;
                }
                foreach ($paths as $p) {
                    if (preg_match('#^'.preg_quote($modules, '#').'([^/]+)/module\.ts$#', $p, $m)
                        && preg_match('/defineModule\(\{.*?\bkey:\s*[\'"]([^\'"]+)[\'"]/s', (string) @file_get_contents($root.'/'.$p), $k)
                        && in_array($k[1], $keys, true)) {
                        $skip[] = $modules.$m[1].'/';
                    }
                }
            }
        }

        $product = is_file($root.'/product.json');
        $parted = $api === 'api/' || $web === 'web/src/modules/' || $phone === 'phone/ui/src/modules/';

        return array_values(array_filter($paths, function (string $p) use ($skip, $product, $parted) {
            if (self::under($p, $skip)) {
                return false;
            }
            if (! $product) {
                return true;
            }
            if (in_array($p, ['README.md', 'CLAUDE.md'], true)) {
                return false;
            }
            if (str_starts_with($p, 'docs/') && ! str_starts_with($p, 'docs/bootbox/') && ! str_starts_with($p, 'docs/help/')) {
                return false;
            }
            $top = strstr($p, '/', true);

            return ! $parted || $top === false || in_array($top, self::ROOT_FOLDERS, true);
        }));
    }

    /** @param  list<string>  $folders */
    private static function under(string $path, array $folders): bool
    {
        foreach ($folders as $folder) {
            if (str_starts_with($path, $folder)) {
                return true;
            }
        }

        return false;
    }
}
