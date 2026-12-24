<?php

namespace App\Modules\Custom\Work\Scenarios\SignIn;

use App\Modules\Kernel\Access\Auth\SignIn\SignInMethod;
use App\Modules\Kernel\Access\Auth\SignIn\SignInRefused;
use Illuminate\Http\Request;

/**
 * A sign-in method of the product's own: an identity service the organization runs (EXAMPLE_ID_URL and
 * EXAMPLE_ID_SECRET in the API's .env). It comes back with the email and a signature of it made with the shared
 * secret; the platform does the rest (the state, the one-time code, the session).
 */
class ExampleIdSignIn implements SignInMethod
{
    public function key(): string
    {
        return 'example-id';
    }

    public function enabled(): bool
    {
        return (string) config('scenarios.example_id_url') !== '' && (string) config('scenarios.example_id_secret') !== '';
    }

    public function label(): string
    {
        return __('Continue with the staff ID');
    }

    public function redirect(string $state): string
    {
        return rtrim((string) config('scenarios.example_id_url'), '/').'/authorize?'.http_build_query(['state' => $state]);
    }

    public function resolve(Request $callback): string
    {
        $email = (string) $callback->query('email', '');
        $signature = (string) $callback->query('signature', '');
        if ($email === '' || ! hash_equals(hash_hmac('sha256', $email, (string) config('scenarios.example_id_secret')), $signature)) {
            throw new SignInRefused('failed');
        }

        return $email;
    }
}
