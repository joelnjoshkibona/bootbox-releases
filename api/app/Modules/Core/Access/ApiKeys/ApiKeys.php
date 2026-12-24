<?php

namespace App\Modules\Core\Access\ApiKeys;

use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * what makes a token an API key, and which permissions a key can be given (those of the routes opened to keys
 * with the `apikey` middleware that the user holds).
 */
final class ApiKeys
{
    /** A key's Sanctum token is named so; session tokens never are. */
    public const TOKEN_PREFIX = 'apikey:';

    /** The start of every key's secret, kept to tell keys apart. */
    public const SECRET_PREFIX = 'bbk_';

    /** The route middleware that opens a route to keys. */
    public const MIDDLEWARE = 'apikey';

    public static function isKey(mixed $token): bool
    {
        return $token instanceof PersonalAccessToken && str_starts_with((string) $token->name, self::TOKEN_PREFIX);
    }

    /** The current request's key, if it is made with one. */
    public static function current(): ?PersonalAccessToken
    {
        $token = auth('sanctum')->user()?->currentAccessToken();

        return self::isKey($token) ? $token : null;
    }

    /** Every permission a route opened to keys asks for (`permission:A|B` gives A and B), sorted. */
    public static function openPermissions(): array
    {
        $out = [];
        foreach (Route::getRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            if (! in_array(self::MIDDLEWARE, $middleware, true)) {
                continue;
            }
            foreach ($middleware as $m) {
                if (is_string($m) && str_starts_with($m, 'permission:')) {
                    foreach (explode('|', substr($m, strlen('permission:'))) as $p) {
                        $out[trim($p)] = true;
                    }
                }
            }
        }
        $out = array_keys($out);
        sort($out);

        return $out;
    }

    /** The scopes $user may give a key: the open permissions they hold. */
    public static function scopesFor(UsersModel $user): array
    {
        return array_values(array_filter(self::openPermissions(), fn ($p) => Gate::forUser($user)->allows('permission', [$p])));
    }
}
