<?php

namespace App\Modules\Kernel\Access\Auth\SignIn;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Sign in with Google: on when the server has a Google client (GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET). The
 * server swaps the authorization code itself and checks the id_token: Google's signature, our client as its
 * audience, Google as its issuer, not expired, and the email verified by Google.
 */
class GoogleSignIn implements SignInMethod
{
    public const AUTHORIZE = 'https://accounts.google.com/o/oauth2/v2/auth';

    public const TOKEN = 'https://oauth2.googleapis.com/token';

    public const CERTS = 'https://www.googleapis.com/oauth2/v3/certs';

    private const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    public function key(): string
    {
        return 'google';
    }

    public function enabled(): bool
    {
        return (string) config('services.google.client_id') !== '' && (string) config('services.google.client_secret') !== '';
    }

    public function label(): string
    {
        return (string) __('auth.sign_in_google');
    }

    public function redirect(string $state): string
    {
        return self::AUTHORIZE.'?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => $this->callback(),
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'prompt' => 'select_account',
        ]);
    }

    public function resolve(Request $callback): string
    {
        if ($callback->query('error') === 'access_denied') {
            throw new SignInRefused('canceled');
        }
        $code = (string) $callback->query('code', '');
        if ($code === '') {
            throw new SignInRefused('failed');
        }
        $token = Http::asForm()->timeout(10)->post(self::TOKEN, [
            'code' => $code,
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'redirect_uri' => $this->callback(),
            'grant_type' => 'authorization_code',
        ]);
        $idToken = (string) ($token->json('id_token') ?? '');
        if (! $token->successful() || $idToken === '') {
            throw new SignInRefused('failed');
        }
        try {
            $claims = (array) JWT::decode($idToken, JWK::parseKeySet($this->certs()));
        } catch (\Throwable) {
            throw new SignInRefused('failed'); // a bad signature, an unknown key or an expired token
        }
        if (($claims['aud'] ?? null) !== config('services.google.client_id') || ! in_array($claims['iss'] ?? null, self::ISSUERS, true)) {
            throw new SignInRefused('failed');
        }
        $email = mb_strtolower(trim((string) ($claims['email'] ?? '')));
        if ($email === '' || ! in_array($claims['email_verified'] ?? false, [true, 'true'], true)) {
            throw new SignInRefused('unverified');
        }

        return $email;
    }

    /** Google's signing keys, kept as long as Google says they may be. */
    private function certs(): array
    {
        $cached = Cache::get('google_sign_in_certs');
        if (is_array($cached)) {
            return $cached;
        }
        $response = Http::timeout(10)->get(self::CERTS);
        if (! $response->successful()) {
            throw new SignInRefused('failed');
        }
        $keys = (array) $response->json();
        preg_match('/max-age=(\d+)/', (string) $response->header('Cache-Control'), $m);
        Cache::put('google_sign_in_certs', $keys, now()->addSeconds(min(86400, (int) ($m[1] ?? 3600))));

        return $keys;
    }

    private function callback(): string
    {
        return rtrim((string) config('app.url'), '/').'/api/auth/google/callback';
    }
}
