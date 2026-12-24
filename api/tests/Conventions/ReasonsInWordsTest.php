<?php

namespace Tests\Conventions;

use Tests\Support\BootboxFiles;
use Tests\TestCase;

/**
 * Code says why in words (kit P144): no comment, string or name in a code file cites a decision number such as P83 or
 * D46. "(P27, P33)" tells a reader nothing until they open another repository, and a D number nothing at all; the
 * reason in words survives a renumbering. Decision numbers live in the kit, the guides, commit messages and the
 * convention tests that enforce a decision (this folder and the phone's conventions.spec.ts), which are not scanned.
 */
class ReasonsInWordsTest extends TestCase
{
    /** The files that are code: everything a developer reads as source, templates and manifests included. */
    private const CODE = '/\.(php|stub|ts|tsx|vue|js|mjs|cjs|sh|py|css|kt|xml|html|yml|yaml|json|example|txt|gitignore)$/';

    /** Where numbers are allowed (a source folder named build/ is code too: web/build, phone/ui/build): the docs and guides, the convention tests, files copied verbatim from the kit (*.kit-<version>.json, the guide builder a new product gets), and vendored or generated files. */
    private const SKIPPED = '#(^|/)(docs/|node_modules/|vendor/|dist/)|^api/tests/Conventions/|/tests/unit/conventions\.spec\.ts$|lucideIcons|\.min\.js$|\.kit-[0-9.]+\.json$#';

    private const NUMBER = '/(?<![A-Za-z0-9_\/.-])[PD]\d{1,3}(?![0-9A-Za-z])/';

    public function test_no_code_file_cites_a_decision_number(): void
    {
        // Bootbox's own files: a product's own modules and docs say what they like (BootboxFiles)
        $root = BootboxFiles::root();
        $paths = BootboxFiles::own($root);
        if ($paths === null) {
            $this->markTestSkipped('Not a git checkout with tracked files yet: commit the product, then this checks its files.');
        }
        $this->assertGreaterThan(100, count($paths), 'the repository is scanned');

        $found = [];
        foreach ($paths as $path) {
            if (! preg_match(self::CODE, $path) || preg_match(self::SKIPPED, $path) || ! is_file($root.'/'.$path)) {
                continue;
            }
            foreach (preg_split('/\R/', (string) file_get_contents($root.'/'.$path)) as $i => $line) {
                if (preg_match_all(self::NUMBER, $line, $m)) {
                    $found[] = $path.':'.($i + 1).': '.implode(', ', $m[0]);
                }
            }
        }

        $this->assertSame([], $found, 'Say the reason in words instead of citing a decision number:'.PHP_EOL.implode(PHP_EOL, $found));
    }
}
