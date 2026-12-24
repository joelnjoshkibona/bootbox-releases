<?php

namespace App\Platform\Support\Export;

use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Support\Languages;
use App\Platform\Support\Words;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\App;

/**
 * The words and value formats of an exported file, in the viewer's language (the request's `lang`, else
 * Accept-Language, SetLocaleMiddleware) and the organization's time zone (its `timezone` setting).
 *
 * The words are the web's own strings: lang/{en,sw}/exports.json is generated from web/src/i18n/locales by
 * `node web/scripts/export-strings.mjs` (a web unit test fails when it is stale), keyed as the web keys them
 * ("locations.users.csv.email") and written in vue-i18n's message format ({name} placeholders, "one | many" plurals). The
 * formats are ports of the web's fmtDT / fmtDay / sinceMonth / toFixed / String() so a file reads as the browser
 * export did (each language's short month names, from its lang/<code>/language.json: as Chrome and Node 22 print them for its Intl tag).
 */
final class ExportText
{
    /** @var array<string, array<string, string>> */
    private static array $loaded = [];

    public function __construct(public readonly string $locale, public readonly string $timezone) {}

    public static function current(): self
    {
        $locale = Languages::pick(App::getLocale());
        $timezone = (string) SettingsModel::getSetting('timezone', config('app.timezone'));

        return new self($locale, in_array($timezone, timezone_identifiers_list(), true) ? $timezone : (string) config('app.timezone'));
    }

    /** t(key, params) / t(key, count) as vue-i18n answers it; a missing key is the key itself (English as fallback). */
    public function t(string $key, array|int|float $params = []): string
    {
        $message = self::messages($this->locale)[$key] ?? self::messages('en')[$key] ?? null;
        if ($message === null) {
            return $key;
        }
        if (! is_array($params)) {
            $n = abs((int) $params);
            $forms = array_map('trim', preg_split('/\s\|\s/', $message) ?: [$message]);
            $choice = count($forms) === 2 ? ($n ? ($n > 1 ? 1 : 0) : 1) : min($n, count($forms) - 1);
            $message = $forms[$choice] ?? $forms[0];
            $params = ['n' => $n, 'count' => $n];
        }

        return preg_replace_callback('/\{\s*(\w+)\s*\}/', fn ($m) => array_key_exists($m[1], $params) ? self::str($params[$m[1]]) : '', $message);
    }

    /** "10 Oct, 10:37" (fmtDT). */
    public function dt(?string $iso): string
    {
        $d = $this->parse($iso);

        return $d ? $d->day.' '.Languages::months($this->locale)[$d->month - 1].', '.$d->format('H:i') : '';
    }

    /** "8 Oct 2026" (fmtDay); a bare YYYY-MM-DD is that day. */
    public function day(?string $iso): string
    {
        $d = $this->parse($iso);

        return $d ? $d->day.' '.Languages::months($this->locale)[$d->month - 1].' '.$d->year : '';
    }

    /** "Oct 2026" (sinceMonth). */
    public function month(?string $iso): string
    {
        $d = $this->parse($iso);

        return $d ? Languages::months($this->locale)[$d->month - 1].' '.$d->year : '';
    }

    /** Today in the organization's time zone, YYYY-MM-DD (the date in a file name). */
    public function today(): string
    {
        return CarbonImmutable::now($this->timezone)->format('Y-m-d');
    }

    /** Number(v).toFixed(dp). */
    public static function fixed(mixed $v, int $dp = 2): string
    {
        $n = round((float) $v, $dp);

        return number_format($n == 0 ? 0.0 : $n, $dp, '.', '');
    }

    /** JavaScript's String(v) for a JSON value: null → '', 1500.0 → "1500", true → "true", [a, b] → "a,b". */
    public static function str(mixed $v): string
    {
        return match (true) {
            $v === null => '',
            is_bool($v) => $v ? 'true' : 'false',
            is_int($v) => (string) $v,
            is_float($v) => is_finite($v) && floor($v) == $v && abs($v) < 1e21 ? sprintf('%.0f', $v) : (string) json_encode($v),
            is_array($v) => implode(',', array_map(fn ($x) => self::str($x), $v)),
            default => (string) $v,
        };
    }

    /** "Arusha Branch - users - 2026-10-15.csv" (exportFileName): the parent, the list, today; only safe characters. */
    public function fileName(string $base, ?string $scopeName = null): string
    {
        $name = ($scopeName !== null && $scopeName !== '' ? $scopeName.' - ' : '').$base.' - '.$this->today();

        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^A-Za-z0-9_ .-]+/', '', $name))).'.csv';
    }

    /** A moment as the browser reads it: an offset or Z is honored, a bare date or time is the organization's wall clock. */
    private function parse(?string $iso): ?CarbonImmutable
    {
        if ($iso === null || trim($iso) === '') {
            return null;
        }
        try {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $iso)) {
                return CarbonImmutable::parse($iso.' 12:00:00', $this->timezone);
            }

            return CarbonImmutable::parse($iso, $this->timezone)->setTimezone($this->timezone);
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array<string, string> */
    private static function messages(string $locale): array
    {
        return self::$loaded[$locale] ??= (function () use ($locale) {
            $file = lang_path($locale.'/exports.json');
            $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

            // the web's words link the platform's terms; a product's names for them apply to its files too
            return is_array($data) ? app(Words::class)->resolve(array_map('strval', $data), $locale) : [];
        })();
    }
}
