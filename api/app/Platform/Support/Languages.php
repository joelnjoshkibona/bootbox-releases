<?php

namespace App\Platform\Support;

/**
 * The product's languages. A language is its folder of words, lang/<code>/ (lang/product/ is a product's own words,
 * not a language), named in its own words by lang/<code>/language.json: { "name": "Kiswahili", "intl": "sw-TZ",
 * "months": [the short month names an export writes] }. A product adds a language by adding the folder; English is the
 * default and the fallback.
 */
class Languages
{
    /** @var array<string, array{name: string, intl: string, months: list<string>}>|null */
    private static ?array $all = null;

    /** @return list<string> the codes, English first, then the others by code */
    public static function codes(): array
    {
        return array_keys(self::all());
    }

    public static function has(?string $code): bool
    {
        return $code !== null && isset(self::all()[$code]);
    }

    /** The code when the product has that language, else English. */
    public static function pick(?string $code): string
    {
        return self::has($code) ? $code : 'en';
    }

    /** Its name in its own words: "English", "Kiswahili". */
    public static function name(string $code): string
    {
        return self::all()[$code]['name'] ?? $code;
    }

    /** The Intl tag its dates and numbers are written with: "en-GB", "sw-TZ". */
    public static function intl(string $code): string
    {
        return self::all()[$code]['intl'] ?? $code;
    }

    /** @return list<string> its twelve short month names, English's when it names none */
    public static function months(string $code): array
    {
        $months = self::all()[$code]['months'] ?? [];

        return count($months) === 12 ? $months : (self::all()['en']['months'] ?? []);
    }

    /** @return list<array{label: string, value: string}> the languages as a select's options */
    public static function options(): array
    {
        return array_map(fn (string $code) => ['label' => self::name($code), 'value' => $code], self::codes());
    }

    /** @return array<string, array{name: string, intl: string, months: list<string>}> */
    private static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }
        $found = [];
        foreach (glob(lang_path('*'), GLOB_ONLYDIR) ?: [] as $dir) {
            $code = basename($dir);
            if ($code === 'product') {
                continue;
            }
            $about = is_file("{$dir}/language.json") ? (array) json_decode((string) file_get_contents("{$dir}/language.json"), true) : [];
            $found[$code] = ['name' => (string) ($about['name'] ?? $code), 'intl' => (string) ($about['intl'] ?? $code), 'months' => array_values((array) ($about['months'] ?? []))];
        }
        uksort($found, fn ($a, $b) => $a === 'en' ? -1 : ($b === 'en' ? 1 : strcmp($a, $b)));

        return self::$all = $found;
    }

    /** Forget what was read (a test that adds a language). */
    public static function flush(): void
    {
        self::$all = null;
    }
}
