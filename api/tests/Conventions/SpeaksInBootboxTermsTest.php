<?php

namespace Tests\Conventions;

use Tests\Support\BootboxFiles;
use Tests\TestCase;

/**
 * Bootbox speaks only in Bootbox and kit terms: no tracked file, and no file path, names a product built on the
 * platform. The names live only in tools/product-names.json, with the words that are legitimate elsewhere (Swahili
 * locale strings, real place names) allowed by path, or on one line by the marker. A product made from Bootbox drops
 * its own name from the check (product.json), so it still never names another product.
 */
class SpeaksInBootboxTermsTest extends TestCase
{
    private const LIST = 'tools/product-names.json';

    public function test_no_tracked_file_names_a_product(): void
    {
        $root = BootboxFiles::root();
        if (! is_file($root.'/'.self::LIST)) {
            $this->markTestSkipped('No '.self::LIST.' in this repository: nothing to check against.');
        }
        $list = json_decode(file_get_contents($root.'/'.self::LIST), true, flags: JSON_THROW_ON_ERROR);
        $names = $this->namesToCheck($root, $list['names']);
        $this->assertNotEmpty($names, 'the list names at least one product');

        // Bootbox's own files (a product's own modules and docs are its own: BootboxFiles). A product just made
        // (new_product.py runs git init, nothing is committed) or downloaded as a zip (no .git) has no tracked files to
        // scan yet: it is checked once it is committed
        $paths = BootboxFiles::own($root);
        if ($paths === null) {
            $this->markTestSkipped('Not a git checkout with tracked files yet: commit the product, then this checks its files.');
        }
        $this->assertGreaterThan(100, count($paths), 'the repository is scanned');

        $found = [];
        foreach ($paths as $path) {
            if ($path === self::LIST || ! is_file($root.'/'.$path)) {
                continue;
            }
            foreach ($this->hits($path, $names, $list) as $name) {
                $found[] = "{$path} (file name): {$name}";
            }
            $text = file_get_contents($root.'/'.$path);
            if ($text === false || str_contains(substr($text, 0, 8000), "\0")) {
                continue; // binary
            }
            foreach (preg_split('/\R/', $text) as $i => $line) {
                if (str_contains($line, $list['marker'])) {
                    continue;
                }
                foreach ($this->hits($path, $names, $list, $line) as $name) {
                    $found[] = $path.':'.($i + 1).": {$name}";
                }
            }
        }

        $this->assertSame([], $found, 'Bootbox speaks in Bootbox and kit terms. Reword these (or, for a word that is legitimate in another sense, allow it in '.self::LIST.'):'.PHP_EOL.implode(PHP_EOL, $found));
    }

    /** @return list<string> the listed names, minus the product's own when this is a product made from Bootbox */
    private function namesToCheck(string $root, array $names): array
    {
        $product = is_file($root.'/product.json') ? json_decode(file_get_contents($root.'/product.json'), true) : null;
        $own = strtolower(($product['name'] ?? '').' '.($product['slug'] ?? ''));

        return array_values(array_filter($names, fn ($n) => $own === ' ' || ! str_contains($own, strtolower($n))));
    }

    /** @return list<string> the names in $text (the path itself when no text is given) that no allow rule covers */
    private function hits(string $path, array $names, array $list, ?string $text = null): array
    {
        $haystack = strtolower($text ?? $path);
        $hits = [];
        foreach ($names as $name) {
            if (! str_contains($haystack, strtolower($name))) {
                continue;
            }
            $allowed = false;
            foreach ($list['allow'] as $rule) {
                if ($text !== null && in_array(strtolower($name), $rule['words'], true)) {
                    foreach ($rule['paths'] as $glob) {
                        $allowed = $allowed || fnmatch($glob, $path);
                    }
                }
            }
            if (! $allowed) {
                $hits[] = $name;
            }
        }

        return $hits;
    }
}
