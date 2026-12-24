<?php

namespace App\Modules\Kernel\Access\Auth;

/**
 * The predictable emailed code (123456) for local and e2e environments, so a user or a Playwright spec can sign in
 * without an inbox. Read through config('app.env'), never env(): once `php artisan config:cache` has run, env() returns
 * null at runtime and the code would silently turn random again. Never on in production.
 */
class FixedOtp
{
    public const CODE = 123456;

    public static function enabled(): bool
    {
        return in_array(config('app.env'), ['local', 'e2e'], true);
    }

    /** The code to issue: the fixed one when enabled, else a random 6-digit number. */
    public static function code(): int
    {
        return self::enabled() ? self::CODE : random_int(0, 999999);
    }
}
