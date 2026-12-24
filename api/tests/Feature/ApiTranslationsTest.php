<?php

namespace Tests\Feature;

use App\Platform\Support\LangPaths;
use App\Platform\Support\Languages;
use Tests\TestCase;

/**
 * the API's Swahili. A Swahili line keeps its English twin's :placeholders. A line not yet in Swahili answers in
 * English (TranslationRulesTest); the missing ones are listed on the test output so they get translated.
 */
class ApiTranslationsTest extends TestCase
{
    private function lines(string $path): array
    {
        $data = str_ends_with($path, '.json') ? json_decode((string) file_get_contents($path), true) : require $path;
        $out = [];
        $walk = function (array $node, string $prefix) use (&$walk, &$out) {
            foreach ($node as $key => $value) {
                is_array($value) && $value !== [] ? $walk($value, $prefix.$key.'.') : $out[$prefix.$key] = is_array($value) ? '' : (string) $value;
            }
        };
        $walk((array) $data, '');

        return $out;
    }

    private function placeholders(string $line): array
    {
        preg_match_all('/:([a-z_]+)/i', $line, $m);
        $names = array_values(array_unique($m[1]));
        sort($names);

        return $names;
    }

    public function test_every_english_file_has_its_twin_in_each_language_and_shared_lines_keep_their_placeholders(): void
    {
        $problems = [];
        foreach (LangPaths::all() as $lang) {
            $files = array_map('basename', glob($lang.'/en/*.{php,json}', GLOB_BRACE) ?: []);
            foreach (array_diff(Languages::codes(), ['en']) as $code) {
                $this->assertEqualsCanonicalizing($files, array_map('basename', glob("{$lang}/{$code}/*.{php,json}", GLOB_BRACE) ?: []), "the same files in {$lang}/en and {$code}");

                foreach ($files as $file) {
                    $en = $this->lines("$lang/en/$file");
                    $theirs = $this->lines("$lang/$code/$file");
                    foreach (array_diff_key($en, $theirs) as $key => $_) {
                        fwrite(STDERR, "not yet in {$code} (English is used): $file $key\n");
                    }
                    foreach (array_diff_key($theirs, $en) as $key => $_) {
                        $problems[] = "$code/$file: extra, not in English: $key";
                    }
                    foreach (array_intersect_key($en, $theirs) as $key => $line) {
                        if ($this->placeholders($line) !== $this->placeholders($theirs[$key])) {
                            $problems[] = "$code/$file: placeholders differ: $key";
                        }
                    }
                }
            }
        }
        $this->assertNotEmpty(LangPaths::files('en'));
        $this->assertSame([], $problems);
    }
}
