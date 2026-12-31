<?php

namespace App\Platform\Support;

use Closure;
use Illuminate\Support\Facades\App;

/**
 * The product's languages. A language is its folder of words, lang/<code>/ (lang/product/ is a product's own words,
 * not a language), named in its own words by lang/<code>/language.json: { "name": "Kiswahili", "intl": "sw-TZ",
 * "months": [the short month names an export writes] }. A product adds a language by adding the folder; English is the
 * default and the fallback.
 *
 * A product that offers only some of them lists their codes in lang/product/languages.json, its main one first: ["en"].
 * Everything here then knows only those (the words of the others stay). English still fills in any message a language lacks.
 */
class Languages
{
    /** @var array<string, array{name: string, intl: string, months: list<string>}>|null */
    private static ?array $all = null;

    /** @var array<string, array{name: string, intl: string, months: list<string>}>|null every language with words, offered or not */
    private static ?array $known = null;

    /** @var list<string>|null a list a test gives; the platform's own tests otherwise run with every language */
    private static ?array $listed = null;

    /** @return list<string> the codes the product offers, its main one first (without a list: English, then the others by code) */
    public static function codes(): array
    {
        return array_keys(self::all());
    }

    public static function has(?string $code): bool
    {
        return $code !== null && isset(self::all()[$code]);
    }

    /** The code when the product offers that language, else its main one. */
    public static function pick(?string $code): string
    {
        return self::has($code) ? $code : self::main();
    }

    /** The product's main language: the first of its list, else English. */
    public static function main(): string
    {
        return self::codes()[0] ?? 'en';
    }

    /**
     * The known languages a list names, in its order; every one of them for no list, or one that names none of them.
     *
     * @param  array<string, array>  $known
     * @param  list<string>|null  $list
     * @return array<string, array>
     */
    public static function offered(array $known, ?array $list): array
    {
        $offered = [];
        foreach ($list ?? [] as $code) {
            if (is_string($code) && isset($known[$code])) {
                $offered[$code] = $known[$code];
            }
        }

        return $offered ?: $known;
    }

    /** @return list<string>|null the product's list, as lang/product/languages.json gives it (null: none) */
    public static function productList(): ?array
    {
        $file = lang_path('product/languages.json');

        return is_file($file) ? array_values((array) json_decode((string) file_get_contents($file), true)) : null;
    }

    /**
     * Work done in a language that is not the request's (UsersModel::inTheirLanguage). No language: the request's own.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function in(?string $code, Closure $work): mixed
    {
        $before = App::getLocale();
        if (self::has($code)) {
            App::setLocale($code);
        }
        try {
            return $work();
        } finally {
            App::setLocale($before);
        }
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

        return count($months) === 12 ? $months : (self::known()['en']['months'] ?? []);
    }

    /** @return list<array{label: string, value: string}> the languages as a select's options */
    public static function options(): array
    {
        return array_map(fn (string $code) => ['label' => self::name($code), 'value' => $code], self::codes());
    }

    /** @return array<string, array{name: string, intl: string, months: list<string>}> */
    private static function all(): array
    {
        return self::$all ??= self::offered(self::known(), self::$listed ?? (app()->runningUnitTests() ? null : self::productList()));
    }

    /** @return array<string, array{name: string, intl: string, months: list<string>}> every language that has words */
    public static function known(): array
    {
        if (self::$known !== null) {
            return self::$known;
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

        return self::$known = $found;
    }

    /**
     * Forget what was read (a test that adds a language), or offer only the languages a test lists.
     *
     * @param  list<string>|null  $listed
     */
    public static function flush(?array $listed = null): void
    {
        self::$all = self::$known = null;
        self::$listed = $listed;
    }
}
