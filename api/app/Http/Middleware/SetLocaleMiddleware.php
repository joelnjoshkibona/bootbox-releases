<?php

namespace App\Http\Middleware;

use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Support\Languages;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * The language a request is answered in, the first of the product's languages found in:
 *  1. `?lang=`;
 *  2. the signed-in user's choice (their profile's `language`);
 *  3. `Accept-Language` (the web and phone apps send the language they show);
 *  4. the organization's Language setting, once the organization is known (organizationsLanguage());
 *  5. the product's main language (English, unless its list of languages starts with another).
 * It is set on every request, so one request's language never stays for the next in the same process.
 */
class SetLocaleMiddleware
{
    /** The request attribute that says whether the request named its language (1–3). */
    public const NAMED = 'locale_named';

    public function handle(Request $request, Closure $next): Response
    {
        $named = $this->known($request->query('lang'))
            ?? $this->known(auth('sanctum')->user()?->language)
            ?? $this->parseAcceptLanguage((string) $request->header('Accept-Language', ''));

        // the main language when none is named (App::setLocale also rewrites config('app.locale'), so that is never read back)
        App::setLocale($named ?? Languages::main());
        $request->attributes->set(self::NAMED, $named !== null);

        return $next($request);
    }

    /** Step 4: a request that named no language speaks its organization's (called once the organization is resolved). */
    public static function organizationsLanguage(Request $request): void
    {
        if ($request->attributes->get(self::NAMED) === false) {
            App::setLocale(Languages::pick((string) SettingsModel::getSetting('language', Languages::main())));
        }
    }

    private function known(mixed $code): ?string
    {
        return is_string($code) && Languages::has($code) ? $code : null;
    }

    private function parseAcceptLanguage(string $header): ?string
    {
        // Accept-Language: sw-TZ,sw;q=0.9,en;q=0.8  →  'sw'
        foreach (explode(',', $header) as $part) {
            $tag = trim(explode(';', $part)[0]);
            $primary = strtolower(explode('-', $tag)[0]);
            if (Languages::has($primary)) {
                return $primary;
            }
        }

        return null;
    }
}
