<?php

namespace App\Modules\Kernel\Content\Help\Services;

use App\Platform\Modules\ModuleRegistry;

/**
 * the user guide is written in docs/help/articles/<lang>/*.md and each module's Help/<lang>/*.md, and built by tools/help/build.js into
 * resources/help/help.json (title, module, area, who, screens, summary, html, text). Every signed-in user may read it.
 * config('help.file') points at the built file; a product rebuilds it whenever an article changes. A switched-off
 * feature's articles are left out, and so are the links to them.
 */
class HelpArticlesService
{
    /**
     * @return list<array> the articles in one language (English when that language has none), without their bodies,
     *                     optionally for one screen and matching every word of a search (title, module, summary, text)
     */
    public function index(string $lang = 'en', ?string $screen = null, ?string $search = null): array
    {
        $lang = $this->language($lang);
        $words = array_filter(preg_split('/\s+/u', mb_strtolower(trim((string) $search))) ?: []);

        return array_values(array_map(
            fn (array $a) => array_diff_key($a, ['html' => 1, 'text' => 1]),
            array_filter($this->all(), function (array $a) use ($lang, $screen, $words) {
                if (($a['lang'] ?? 'en') !== $lang || ($screen !== null && ! in_array($screen, $a['screens'] ?? [], true))) {
                    return false;
                }
                $hay = mb_strtolower(implode(' ', [$a['title'] ?? '', $a['area'] ?? '', $a['module'] ?? '', $a['summary'] ?? '', $a['text'] ?? '']));
                foreach ($words as $word) {
                    if (! str_contains($hay, $word)) {
                        return false;
                    }
                }

                return true;
            })
        ));
    }

    /** another language is another folder; a language with no articles reads the English ones. */
    public function language(string $lang): string
    {
        foreach ($this->all() as $article) {
            if (($article['lang'] ?? 'en') === $lang) {
                return $lang;
            }
        }

        return 'en';
    }

    /** The path of one marked picture, or null: only a plain file name inside the shots folder ("<id>-<n>__desktop-light.png"; desktop, phone or the phone app, light or dark). */
    public function shot(string $file): ?string
    {
        if (! preg_match('/^[a-z0-9-]+-\d+__(desktop|phone|app)-(light|dark)\.png$/', $file)) {
            return null;
        }
        $path = rtrim((string) config('help.shots'), '/').'/'.$file;

        return is_file($path) ? $path : null;
    }

    public function find(string $id, string $lang = 'en'): ?array
    {
        $lang = $this->language($lang);
        foreach ($this->all() as $article) {
            if ($article['id'] === $id && ($article['lang'] ?? 'en') === $lang) {
                return $article;
            }
        }

        return null;
    }

    /** @return list<array> the built articles, less those of a module that is switched off */
    private function all(): array
    {
        $file = config('help.file');
        if (! $file || ! is_file($file)) {
            return [];
        }
        $articles = json_decode((string) file_get_contents($file), true) ?: [];
        $off = array_diff(array_keys(ModuleRegistry::all()), array_keys(ModuleRegistry::enabled()));
        $shown = array_values(array_filter($articles, fn (array $a) => ! in_array($a['module'] ?? '', $off, true)));
        // Everything you can do: its lines of a module that is off go, and a heading left with none
        foreach ($shown as &$a) {
            if (isset($a['html']) && $off !== [] && str_contains($a['html'], '<li data-module=')) {
                $a['html'] = preg_replace('#<li data-module="('.implode('|', array_map(fn ($m) => preg_quote($m, '#'), $off)).')">.*?</li>#s', '', $a['html']);
                $a['html'] = preg_replace('#<h3>[^<]*</h3>\s*<ul></ul>#', '', $a['html']);
            }
        }
        unset($a);
        $ids = array_column($shown, 'id');

        return array_map(fn (array $a) => isset($a['related'])
            ? ['related' => array_values(array_intersect($a['related'], $ids))] + $a
            : $a, $shown);
    }
}
