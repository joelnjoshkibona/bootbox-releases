<?php

namespace App\Modules\Kernel\Access\Auth\Tests;

use App\Modules\Kernel\Access\Auth\Services\Auth\LoginIdentifier;
use App\Modules\Kernel\Access\Auth\SignIn\GoogleSignIn;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\System\Logs\LoginHistoryModel;
use App\Modules\Kernel\Users\Users\Contracts\Invitations;
use App\Modules\Kernel\Users\Users\UsersModel;
use Firebase\JWT\JWT;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Sign in with Google, with Google faked: its token endpoint answers an id_token signed with a key made here, its
 * certs endpoint serves that key. An active user signs in with no second step; an invited user is activated; an
 * unknown, unverified or deactivated email is refused; a forged token is refused; a state and a code work once; the
 * method is off without a client.
 */
class GoogleSignInTest extends TestCase
{
    private const CLIENT = 'client-123.apps.googleusercontent.com';

    private \OpenSSLAsymmetricKey $key;

    private array $claims = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.google.client_id' => self::CLIENT, 'services.google.client_secret' => 'secret', 'app.frontend_url' => 'https://app.test']);
        $this->key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $public = openssl_pkey_get_details($this->key)['rsa'];
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        Http::fake([
            GoogleSignIn::TOKEN => fn () => Http::response(['id_token' => JWT::encode($this->claims + ['iss' => 'https://accounts.google.com', 'aud' => self::CLIENT, 'exp' => time() + 300, 'iat' => time()], $this->key, 'RS256', 'k1')]),
            GoogleSignIn::CERTS => Http::response(['keys' => [['kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'kid' => 'k1', 'n' => $b64($public['n']), 'e' => $b64($public['e'])]]], 200, ['Cache-Control' => 'max-age=600']),
        ]);
    }

    /** The round trip: redirect (a state), Google's callback, and where the browser is sent; returns the fragment. */
    private function signIn(string $email, bool $verified = true, array $more = []): array
    {
        $this->claims = ['email' => $email, 'email_verified' => $verified] + $more;
        $to = $this->get('/api/auth/google/redirect?redirect=/kilima-retail/users')->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url((string) $to, PHP_URL_QUERY), $q);
        $back = $this->get('/api/auth/google/callback?'.http_build_query(['state' => $q['state'], 'code' => 'abc']))->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url((string) $back, PHP_URL_FRAGMENT), $fragment);

        return ['to' => $to, 'back' => $back, 'state' => $q['state']] + $fragment;
    }

    private function exchange(string $code): TestResponse
    {
        return $this->postJson('/api/auth/google/exchange', ['code' => $code]);
    }

    public function test_an_active_user_signs_in_with_no_second_step_and_the_history_says_google(): void
    {
        $user = UsersModel::factory()->create(['email' => 'amina@kilima.test', 'status_id' => StatusesModel::ACTIVE]);
        $r = $this->signIn('Amina@Kilima.test');
        $this->assertStringStartsWith(GoogleSignIn::AUTHORIZE.'?', $r['to']);
        $this->assertStringContainsString('prompt=select_account', $r['to']);
        $this->assertStringStartsWith('https://app.test/login/google?redirect=%2Fkilima-retail%2Fusers#code=', $r['back']);

        $this->exchange($r['code'])->assertOk()->assertJsonPath('data.next', 'done')->assertJsonPath('data.user.id', $user->id)->assertJsonStructure(['data' => ['token']]);
        $this->assertSame('google', LoginHistoryModel::query()->where('user_id', $user->id)->latest('id')->value('method'));
        $this->exchange($r['code'])->assertStatus(422); // a code works once
    }

    public function test_an_invited_user_is_activated_and_their_invitation_used(): void
    {
        $this->needsModule('UserInvitations');
        $user = UsersModel::factory()->create(['email' => 'zawadi@kilima.test', 'status_id' => StatusesModel::PENDING]);
        app(Invitations::class)->send($user->id);
        $this->exchange($this->signIn('zawadi@kilima.test')['code'])->assertOk();
        $this->assertSame(StatusesModel::ACTIVE, (string) $user->refresh()->status_id);
        $this->assertNotNull(DB::table('user_invitations')->where('user_id', $user->id)->value('consumed_at'));
    }

    public function test_an_unknown_unverified_or_deactivated_email_is_refused_and_nobody_is_made(): void
    {
        $r = $this->signIn('stranger@gmail.com');
        $this->assertSame(['not_invited', LoginIdentifier::maskEmail('stranger@gmail.com')], [$r['error'], $r['email']]);
        $this->assertDatabaseMissing('users', ['email' => 'stranger@gmail.com']);

        UsersModel::factory()->create(['email' => 'rehema@kilima.test', 'status_id' => StatusesModel::ACTIVE]);
        $this->assertSame('unverified', $this->signIn('rehema@kilima.test', false)['error']);

        UsersModel::factory()->create(['email' => 'gone@kilima.test', 'status_id' => StatusesModel::INACTIVE]);
        $this->assertSame('failed', $this->signIn('gone@kilima.test')['error']);
    }

    public function test_a_token_for_another_client_or_a_forged_one_is_refused(): void
    {
        UsersModel::factory()->create(['email' => 'amina@kilima.test', 'status_id' => StatusesModel::ACTIVE]);
        $this->assertSame('failed', $this->signIn('amina@kilima.test', true, ['aud' => 'someone-else'])['error']);

        $this->key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]); // not the key Google serves
        $this->assertSame('failed', $this->signIn('amina@kilima.test')['error']);
    }

    public function test_a_state_works_once_and_a_cancel_goes_back_to_the_form_quietly(): void
    {
        UsersModel::factory()->create(['email' => 'amina@kilima.test', 'status_id' => StatusesModel::ACTIVE]);
        $r = $this->signIn('amina@kilima.test');
        $again = $this->get('/api/auth/google/callback?'.http_build_query(['state' => $r['state'], 'code' => 'abc']))->headers->get('Location');
        $this->assertStringEndsWith('#error=failed', (string) $again);

        $to = $this->get('/api/auth/google/redirect')->headers->get('Location');
        parse_str((string) parse_url((string) $to, PHP_URL_QUERY), $q);
        $this->get('/api/auth/google/callback?'.http_build_query(['state' => $q['state'], 'error' => 'access_denied']))->assertRedirect('https://app.test/login');
    }

    public function test_without_a_google_client_nothing_is_shown_and_the_routes_are_gone(): void
    {
        $this->getJson('/api/auth/methods')->assertOk()->assertJsonPath('data.0.key', 'google')->assertJsonPath('data.0.label', 'Continue with Google');
        config(['services.google.client_id' => null]);
        $this->getJson('/api/auth/methods')->assertOk()->assertJsonPath('data', []);
        $this->getJson('/api/auth/google')->assertOk()->assertJsonPath('data.enabled', false);
        $this->get('/api/auth/google/redirect')->assertNotFound();
        $this->postJson('/api/auth/google/exchange', ['code' => 'x'])->assertNotFound();
    }

    public function test_started_on_the_phone_it_comes_back_to_the_phone_with_the_code_in_the_query(): void
    {
        config(['app.phone_sign_in_scheme' => 'exampleapp']);
        $user = UsersModel::factory()->create(['email' => 'omari@kilima.test', 'status_id' => StatusesModel::ACTIVE]);
        $this->getJson('/api/auth/methods?from=phone')->assertOk()->assertJsonPath('data.0.key', 'google');

        $this->claims = ['email' => 'omari@kilima.test', 'email_verified' => true];
        $to = $this->get('/api/auth/google/redirect?from=phone')->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url((string) $to, PHP_URL_QUERY), $q);
        $back = (string) $this->get('/api/auth/google/callback?'.http_build_query(['state' => $q['state'], 'code' => 'abc']))->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith('exampleapp://login/google?code=', $back);
        parse_str((string) parse_url($back, PHP_URL_QUERY), $query);
        $this->exchange($query['code'])->assertOk()->assertJsonPath('data.user.id', $user->id);

        // a refusal comes back to the phone too
        $this->claims = ['email' => 'nobody@kilima.test', 'email_verified' => true];
        $to = $this->get('/api/auth/google/redirect?from=phone')->headers->get('Location');
        parse_str((string) parse_url((string) $to, PHP_URL_QUERY), $q);
        $refused = (string) $this->get('/api/auth/google/callback?'.http_build_query(['state' => $q['state'], 'code' => 'abc']))->headers->get('Location');
        $this->assertStringStartsWith('exampleapp://login/google?error=', $refused);
    }

    public function test_the_phone_is_offered_no_method_while_it_has_no_way_back(): void
    {
        foreach ([null, 'https', 'javascript', 'not a scheme'] as $scheme) {
            config(['app.phone_sign_in_scheme' => $scheme]);
            $this->getJson('/api/auth/methods?from=phone')->assertOk()->assertJsonPath('data', []);
            $this->get('/api/auth/google/redirect?from=phone')->assertNotFound();
        }
        $this->getJson('/api/auth/methods')->assertOk()->assertJsonPath('data.0.key', 'google'); // the web still has it
    }
}
