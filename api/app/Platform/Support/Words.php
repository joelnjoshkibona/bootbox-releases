<?php

namespace App\Platform\Support;

/**
 * A product's words over the platform's, the same as the web and phone apps do it. The platform's terms
 * (lang/{locale}/terms.json: organization and location, each one, many and with its article) are linked from its
 * messages as vue-i18n links them, "@:{'terms.location'}" or "@.lower:{'terms.locations'}"; a product renames them, and
 * replaces whole messages by key ("mail.sign_in.subject"), in lang/product/{locale}.json, which Bootbox never writes:
 *
 *   { "terms": { "location": "Depot", "locations": "Depots", "aLocation": "a depot" },
 *     "messages": { "messages.not_found_here": "This record wasn't found, or it isn't at your depot." } }
 *
 * Swahili is optional: a key the product leaves out keeps the platform's Swahili.
 */
final class Words
{
    /** A linked term, braced or bare, with its optional modifier. */
    private const LINKED = '/@(?:\.(lower|upper|capitalize))?:(?:\{\'terms\.(\w+)\'\}|terms\.(\w+))/';

    /** @var array<string, array<string, string>> terms by locale */
    private array $terms = [];

    /** @var array<string, array<string, mixed>> a product's words file by locale */
    private array $product = [];

    public function __construct(private readonly string $langPath) {}

    /**
     * A group's lines with the product's replacements for that group laid over them and every linked term spelled
     * out in the locale's words.
     *
     * @param  array<string, mixed>  $lines
     * @return array<string, mixed>
     */
    public function apply(array $lines, string $locale, string $group): array
    {
        foreach ($this->product($locale)['messages'] ?? [] as $key => $text) {
            if (is_string($text) && str_starts_with($key, $group.'.')) {
                data_set($lines, substr($key, strlen($group) + 1), $text);
            }
        }

        return $this->resolve($lines, $locale);
    }

    /**
     * The lines found by their own words (lang/{locale}.json, and a message written out in English in the code) with the
     * product's replacements laid over them: a product's "messages" key with no group ("Record created successfully")
     * replaces that message.
     *
     * @param  array<string, mixed>  $lines
     * @return array<string, mixed>
     */
    public function applyToSentences(array $lines, string $locale): array
    {
        foreach ($this->product($locale)['messages'] ?? [] as $key => $text) {
            if (is_string($text) && self::isSentence($key)) {
                $lines[$key] = $text;
            }
        }

        return $this->resolve($lines, $locale);
    }

    /** A message's key that is the message itself ("Record created successfully"), not a group's key ("auth.saved"). */
    public static function isSentence(string $key): bool
    {
        return str_contains($key, ' ') || ! str_contains($key, '.');
    }

    /**
     * Every linked term in these lines spelled out in the locale's words; lines that link none are left as they are.
     *
     * @template T of array|string
     *
     * @param  T  $lines
     * @return T
     */
    public function resolve(array|string $lines, string $locale): array|string
    {
        if (is_array($lines)) {
            return array_map(fn ($line) => is_array($line) || is_string($line) ? $this->resolve($line, $locale) : $line, $lines);
        }
        if (! str_contains($lines, '@')) {
            return $lines;
        }
        $terms = $this->terms($locale);

        return (string) preg_replace_callback(self::LINKED, function (array $m) use ($terms) {
            $word = $terms[$m[2] !== '' ? $m[2] : $m[3]] ?? $m[0];

            return match ($m[1]) {
                'lower' => mb_strtolower($word),
                'upper' => mb_strtoupper($word),
                'capitalize' => mb_strtoupper(mb_substr($word, 0, 1)).mb_substr($word, 1),
                default => $word,
            };
        }, $lines);
    }

    /** @return array<string, string> the platform's terms with the product's laid over them; English fills a gap */
    public function terms(string $locale): array
    {
        return $this->terms[$locale] ??= array_merge(
            $locale === 'en' ? [] : $this->terms('en'),
            $this->json("{$locale}/terms.json"),
            $this->product($locale)['terms'] ?? [],
        );
    }

    /** @return array<string, mixed> */
    private function product(string $locale): array
    {
        return $this->product[$locale] ??= $this->json("product/{$locale}.json");
    }

    /** @return array<string, mixed> */
    private function json(string $file): array
    {
        $path = $this->langPath.'/'.$file;
        $data = is_file($path) ? json_decode((string) file_get_contents($path), true) : null;

        return is_array($data) ? $data : [];
    }
}
