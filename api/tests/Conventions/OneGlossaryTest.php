<?php

namespace Tests\Conventions;

use Tests\Support\BootboxFiles;
use Tests\TestCase;

/**
 * One glossary (the kit's CONTEXT.md): American spelling in every tracked text file and file name, and none of the
 * words the kit says to avoid in English text. The kit's words come from tools/glossary/kit.json (a copy of the kit,
 * made by tools/glossary/build.mjs); which of them are looked for, and what is allowed, is tools/glossary/check.json.
 * Names in code the kit's words replaced must not come back (code_names). A line with the marker `glossary: allow` is
 * left as it is.
 */
class OneGlossaryTest extends TestCase
{
    private const DIR = 'tools/glossary';

    /** @var array<string, mixed> */
    private array $check;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        // the repository's root, the api's parent in Bootbox or the api itself when it is a product's only part
        $this->root = BootboxFiles::root();
        if (! is_file($this->root.'/'.self::DIR.'/check.json')) {
            $this->markTestSkipped('No '.self::DIR.' in this repository: nothing to check against.');
        }
        $this->check = $this->glossary('check.json');
    }

    public function test_every_word_looked_for_is_one_the_kit_says_to_avoid(): void
    {
        $kit = $this->glossary('kit.json');
        $avoided = collect($kit['terms'])->flatMap(fn ($t) => $t['avoid'])->map(fn ($w) => mb_strtolower($w));

        $this->assertSame('American', $kit['spelling'], 'the kit spells the American way');
        foreach ($this->check['words']['check'] as $word) {
            $this->assertContains(mb_strtolower($word), $avoided, "check.json looks for \"{$word}\", which the kit does not say to avoid");
        }
    }

    public function test_spelling_is_american_in_every_tracked_file_and_file_name(): void
    {
        $found = [];
        foreach ($this->trackedText() as $path => $lines) {
            if (! str_contains($path, $this->check['allow']['file_names']) && ($w = $this->british(basename($path)))) {
                $found[] = "{$path} (file name): {$w}";
            }
            foreach ($lines ?? [] as $i => $line) {
                if ($w = $this->british($line)) {
                    $found[] = $path.':'.($i + 1).": {$w}";
                }
            }
        }

        $this->assertSame([], $found, 'Spell these the American way (tools/glossary/check.json names the American word):'.PHP_EOL.implode(PHP_EOL, array_slice($found, 0, 60)));
    }

    public function test_english_text_has_none_of_the_words_the_kit_avoids(): void
    {
        $words = implode('|', array_map(fn ($w) => preg_quote($w, '/'), $this->check['words']['check']));
        // a whole word, in any case, with its plural: never inside a code name ($personal, Users.impersonate)
        $pattern = '/(?<![\w$\/\\\\.`\'"{-])('.$words.')(?:s|\'s)?(?![\w\/\\\\`\'"}-])/i';

        $found = [];
        foreach ($this->trackedText() as $path => $lines) {
            foreach ($this->englishText($path, $lines ?? []) as $i => $text) {
                if (preg_match($pattern, $text, $m)) {
                    $found[] = $path.':'.($i + 1).": {$m[1]}";
                }
            }
        }

        $this->assertSame([], $found, 'Use the kit\'s word instead (user, organization, Bootbox):'.PHP_EOL.implode(PHP_EOL, array_slice($found, 0, 60)));
    }

    public function test_code_names_renamed_to_the_kits_words_do_not_come_back(): void
    {
        $found = [];
        foreach ($this->trackedText() as $path => $lines) {
            foreach ($lines ?? [] as $i => $line) {
                foreach ($this->check['code_names']['patterns'] as $p) {
                    if (preg_match('~'.$p['old'].'~', $line, $m)) {
                        $found[] = $path.':'.($i + 1).": {$m[0]} → {$p['new']}";
                    }
                }
            }
        }

        $this->assertSame([], $found, 'A name the kit\'s words replaced (tools/glossary/check.json, code_names):'.PHP_EOL.implode(PHP_EOL, array_slice($found, 0, 60)));
    }

    /** @return array<string, mixed> */
    private function glossary(string $file): array
    {
        return json_decode((string) file_get_contents($this->root.'/'.self::DIR.'/'.$file), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * Each of Bootbox's tracked files (BootboxFiles: a product's own work is left out) outside the allowed paths: its lines, with the marked lines and the allowed text taken out, or
     * null for a binary file (whose name is still checked).
     *
     * @return array<string, ?array<int, string>>
     */
    private function trackedText(): array
    {
        $paths = BootboxFiles::own($this->root);
        if ($paths === null) {
            $this->markTestSkipped('Not a git checkout with tracked files yet: commit, then this checks the files.');
        }
        $this->assertGreaterThan(100, count($paths), 'the repository is scanned');

        $allowed = array_map(fn ($p) => '~'.$p.'~', $this->check['allow']['patterns']);
        $out = [];
        foreach ($paths as $path) {
            if (array_filter($this->check['allow']['paths'], fn ($p) => str_starts_with($path, $p))
                || array_filter($this->check['allow']['endings'], fn ($e) => str_ends_with($path, $e))
                || ! is_file($this->root.'/'.$path)) {
                continue;
            }
            $text = (string) file_get_contents($this->root.'/'.$path);
            if (str_contains(substr($text, 0, 8000), "\0")) {
                $out[$path] = null;

                continue;
            }
            $lines = [];
            foreach (preg_split('/\R/', $text) as $i => $line) {
                $lines[$i] = str_contains($line, $this->check['marker']) ? '' : preg_replace($allowed, '', $line);
            }
            $out[$path] = $lines;
        }

        return $out;
    }

    /** The first British spelling in a line, or null. */
    private function british(string $text): ?string
    {
        foreach ($this->check['spelling']['patterns'] as $p) {
            if (preg_match('~[a-z]*'.$p['british'].'[a-z]*~i', $text, $m)) {
                return $m[0].' → '.$p['american'];
            }
        }

        return null;
    }

    /**
     * The English text of a file, by line: the values of an English wording file, the docs outside their code blocks,
     * and whole-line comments in code.
     *
     * @param  array<int, string>  $lines
     * @return array<int, string>
     */
    private function englishText(string $path, array $lines): array
    {
        $out = [];
        if (str_ends_with($path, '.json') && (str_contains($path, '/locales/en/') || str_starts_with($path, 'api/lang/en/') || preg_match('#^api/app/Modules/.+/Lang/en/#', $path))) {
            foreach ($lines as $i => $line) {
                // a quoted string not followed by a colon is a value; a key stays as it is
                if (preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"(?!\s*:)/', $line, $m)) {
                    $out[$i] = implode(' ', $m[1]);
                }
            }
        } elseif (str_ends_with($path, '.md')) {
            $fence = false;
            foreach ($lines as $i => $line) {
                if (str_starts_with(ltrim($line), '```')) {
                    $fence = ! $fence;
                } elseif (! $fence) {
                    $out[$i] = $line;
                }
            }
        } elseif (preg_match('/\.(php|ts|vue|mjs|js|sh|py)$/', $path)) {
            foreach ($lines as $i => $line) {
                if (preg_match('/^\s*(?:\*|\/\/|\/\*|#|<!--)\s?(.*)$/', $line, $m)) {
                    $out[$i] = $m[1];
                }
            }
        }

        return $out;
    }
}
