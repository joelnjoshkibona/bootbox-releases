<?php

namespace App\Modules\Kernel\Access\Auth\SignIn;

use Illuminate\Http\Request;

/**
 * A way to sign in besides a password (Google is the first). A method sends the browser to its provider and, on the
 * way back, gives the verified email; finding the user, the one-time code and the session are the platform's. A
 * product adds one by implementing this and tagging its class `sign-in-methods` in a provider of its own module.
 */
interface SignInMethod
{
    /** The address part: /auth/{key}/…, and the web's /login/{key}. */
    public function key(): string;

    /** Whether the server is set up for it (its client keys); a method that is off is never shown. */
    public function enabled(): bool;

    /** The button's words ("Continue with Google"). */
    public function label(): string;

    /** The provider's address to send the browser to, carrying $state back. */
    public function redirect(string $state): string;

    /**
     * The verified email of whoever the provider signed in, from its callback request.
     *
     * @throws SignInRefused when canceled, unverified or anything else went wrong
     */
    public function resolve(Request $callback): string;
}
