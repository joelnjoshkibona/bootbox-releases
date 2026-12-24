<?php

namespace Tests\Feature;

use App\Platform\Support\LangPaths;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Tests\TestCase;

/**
 * The language rules (owner, 2026-11-07): English is the default and the fallback. Every key has English text, and
 * every key the code asks for exists in English, so no response, error, validation or success message ever shows a
 * raw key. A line with no Swahili yet answers in English.
 */
class TranslationRulesTest extends TestCase
{
    private function lines(string $path): array
    {
        $data = str_ends_with($path, '.json') ? json_decode((string) file_get_contents($path), true) : require $path;
        $out = [];
        $walk = function (array $node, string $prefix) use (&$walk, &$out) {
            foreach ($node as $key => $value) {
                if (is_array($value)) {
                    $walk($value, $prefix.$key.'.'); // an empty group (validation.attributes) holds no line
                } else {
                    $out[$prefix.$key] = (string) $value;
                }
            }
        };
        $walk((array) $data, '');

        return $out;
    }

    public function test_every_key_has_english_text(): void
    {
        $empty = [];
        foreach (LangPaths::files('en') as $file) {
            foreach ($this->lines($file) as $key => $line) {
                if (trim($line) === '') {
                    $empty[] = basename($file).": {$key}";
                }
            }
        }
        $this->assertSame([], $empty, 'every key needs its English words');
    }

    public function test_every_key_the_code_asks_for_exists_in_english(): void
    {
        $groups = array_map(fn ($f) => pathinfo($f, PATHINFO_FILENAME), LangPaths::files('en'));
        $missing = [];
        foreach (File::allFiles(app_path()) as $file) {
            if (! str_ends_with($file->getFilename(), '.php')) {
                continue;
            }
            preg_match_all("/(?:__|trans|Lang::get)\\(\\s*'([a-z_]+)\\.([A-Za-z0-9_.]+)'/", $file->getContents(), $m, PREG_SET_ORDER);
            foreach ($m as [, $group, $rest]) {
                if (! in_array($group, $groups, true)) {
                    continue; // a sentence key or another package's namespace
                }
                $key = "{$group}.{$rest}";
                if (! Lang::has($key, 'en', false)) {
                    $missing[] = $file->getRelativePathname().": {$key}";
                }
            }
        }
        $this->assertSame([], array_values(array_unique($missing)), 'the code asks for keys English does not have');
    }

    public function test_a_line_with_no_swahili_answers_in_english_never_the_key(): void
    {
        $this->assertSame('en', config('app.fallback_locale'));
        App::setLocale('sw');
        $translator = app('translator');
        $translator->addLines(['messages.only_in_english' => 'Only in English'], 'en');

        $this->assertSame('Only in English', __('messages.only_in_english'));
        $this->assertNotSame('validation.required', __('validation.required', ['attribute' => 'jina']));
    }

    public function test_responses_speak_swahili_when_asked_and_english_otherwise(): void
    {
        $sw = $this->postJson('/api/auth/login', [], ['Accept-Language' => 'sw'])->assertStatus(422)->json('message');
        $en = $this->postJson('/api/auth/login', [], ['Accept-Language' => 'en'])->assertStatus(422)->json('message');
        foreach ([$sw, $en] as $message) {
            $this->assertDoesNotMatchRegularExpression('/^[a-z_]+\.[a-z_.]+$/', (string) $message, 'a raw key reached the response');
        }
        $this->assertNotSame($en, $sw);
    }
}
