<?php

namespace App\Modules\Kernel\Access\Auth\Tests;

use App\Modules\Kernel\Access\Auth\FixedOtp;
use App\Modules\Kernel\Access\Auth\OTPModel;
use App\Modules\Kernel\Access\Auth\TrustedDeviceModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersFactory;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Exercises the two-step Sanctum login flow: username/password login
 * (which issues a login_token and sends an OTP), followed by OTP
 * confirmation (which returns the real Sanctum bearer token).
 *
 * ResendOtpService issues the fixed OTP "123456" when config('app.env') is
 * local or e2e (FixedOtp). phpunit.xml sets APP_ENV=testing, so setUp()
 * switches the config to local and the fixed code path is exercised
 * deterministically without inspecting the hashed OTP.
 */
class LoginOtpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The fixed code (123456) follows config('app.env') (FixedOtp), so the test switches the config, not the process env.
        config(['app.env' => 'local']);
    }

    public function test_the_fixed_code_follows_the_config_even_when_the_process_env_differs(): void
    {
        // A cached config (php artisan config:cache) is what the app reads; env() would return null there. Simulate it:
        // the config says local while the process env says production, and 123456 must still be the code.
        putenv('APP_ENV=production');
        $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'production';
        try {
            $token = $this->postJson('/api/auth/login', ['username' => 'developer', 'password' => 'developer'])->assertOk()->json('data.login_token');
            $this->postJson('/api/auth/otp/confirm', ['login_token' => $token, 'code' => '123456', 'type' => 'login'])->assertOk();
        } finally {
            putenv('APP_ENV=testing');
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
        }
    }

    public function test_the_fixed_code_is_only_on_in_local_and_e2e(): void
    {
        foreach (['local' => true, 'e2e' => true, 'staging' => false, 'production' => false, 'testing' => false] as $env => $on) {
            config(['app.env' => $env]);
            $this->assertSame($on, FixedOtp::enabled(), $env);
        }
    }

    public function test_login_then_otp_confirm_returns_a_working_sanctum_token(): void
    {
        $loginResponse = $this->postJson('/api/auth/login', [
            'username' => 'developer',
            'password' => 'developer',
        ]);

        $loginResponse->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'code',
                'message',
                'data' => ['next', 'login_token', 'masked_email', 'message', 'expires_at'],
            ])
            ->assertJsonPath('data.next', 'email_otp');

        $loginToken = $loginResponse->json('data.login_token');
        $this->assertNotEmpty($loginToken);

        $confirmResponse = $this->postJson('/api/auth/otp/confirm', [
            'login_token' => $loginToken,
            'identifier' => 'developer',
            'code' => '123456',
            'type' => 'login',
        ]);

        $confirmResponse->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'code',
                'message',
                'data' => ['token', 'token_type', 'expires_at', 'user', 'open_org'],
            ]);

        $token = $confirmResponse->json('data.token');
        $this->assertNotEmpty($token);
        $this->assertSame('developer', $confirmResponse->json('data.user.username'));
        $this->assertArrayNotHasKey('two_factor_secret', $confirmResponse->json('data.user'));
        $this->assertNull($confirmResponse->json('data.open_org'));

        // The returned Sanctum token must work against a protected route.
        $profileResponse = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/profile');

        $profileResponse->assertStatus(200);
    }

    public function test_login_with_wrong_password_is_rejected(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'username' => 'developer',
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(422);
    }

    public function test_otp_confirm_with_wrong_code_is_rejected(): void
    {
        $loginResponse = $this->postJson('/api/auth/login', [
            'username' => 'developer',
            'password' => 'developer',
        ]);

        $loginToken = $loginResponse->json('data.login_token');

        $response = $this->postJson('/api/auth/otp/confirm', [
            'login_token' => $loginToken,
            'identifier' => 'developer',
            'code' => '000000',
            'type' => 'login',
        ]);

        $response->assertStatus(422);
    }

    // ── Second step, trusted devices, lockout, token lifetime ──────────────

    private function makeUser(array $attributes = []): UsersModel
    {
        return UsersModel::factory()->create(array_merge([
            'username' => 'zawadi',
            'email' => 'zawadi@kilima.example',
            'phone' => '+255700054298',
            'password' => 'secret-pass',
        ], $attributes));
    }

    private function login(array $payload = []): TestResponse
    {
        return $this->postJson('/api/auth/login', array_merge(['username' => 'zawadi', 'password' => 'secret-pass'], $payload));
    }

    private function totp(): string
    {
        return (new Google2FA)->getCurrentOtp(UsersFactory::TWO_FACTOR_SECRET);
    }

    public function test_email_otp_user_gets_masked_email_and_confirm_returns_user_and_expiry(): void
    {
        $this->makeUser();

        $login = $this->login()->assertOk()
            ->assertJsonPath('data.next', 'email_otp')
            ->assertJsonPath('data.masked_email', 'z•••@kilima.example');

        $confirm = $this->postJson('/api/auth/otp/confirm', [
            'login_token' => $login->json('data.login_token'),
            'code' => '123456',
        ])->assertOk();

        $this->assertSame('zawadi', $confirm->json('data.user.username'));
        $this->assertArrayNotHasKey('device_token', $confirm->json('data'));
    }

    public function test_totp_user_is_sent_to_the_authenticator_step_and_no_email_goes_out(): void
    {
        $user = $this->makeUser();
        $user->forceFill(UsersModel::factory()->withTwoFactor()->make()->only(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']))->save();

        $login = $this->login()->assertOk()->assertJsonPath('data.next', 'totp');
        $this->assertArrayNotHasKey('masked_email', $login->json('data'));
        $this->assertSame(0, OTPModel::query()->where('user_id', $user->id)->count());

        $confirm = $this->postJson('/api/auth/otp/confirm', [
            'login_token' => $login->json('data.login_token'),
            'code' => $this->totp(),
        ])->assertOk();

        $this->withHeader('Authorization', 'Bearer '.$confirm->json('data.token'))->getJson('/api/profile')->assertOk();
    }

    public function test_totp_user_cannot_pass_with_the_emailed_code_or_a_wrong_code(): void
    {
        $user = $this->makeUser();
        $user->forceFill(UsersModel::factory()->withTwoFactor()->make()->only(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']))->save();

        $token = $this->login()->json('data.login_token');

        $this->postJson('/api/auth/otp/confirm', ['login_token' => $token, 'code' => '123456'])
            ->assertStatus(422)->assertJsonValidationErrors('code');
        $this->postJson('/api/auth/otp/confirm', ['login_token' => $token, 'code' => 'abcdef'])
            ->assertStatus(422)->assertJsonValidationErrors('code');
    }

    public function test_recovery_code_works_once(): void
    {
        $user = $this->makeUser();
        $user->forceFill(UsersModel::factory()->withTwoFactor()->make()->only(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']))->save();

        $first = $this->login()->json('data.login_token');
        $this->postJson('/api/auth/otp/confirm', ['login_token' => $first, 'recovery_code' => 'ABCD-EF01'])
            ->assertOk()->assertJsonStructure(['data' => ['token']]);
        $this->assertSame(['2345-6789'], $user->fresh()->two_factor_recovery_codes);

        $second = $this->login()->json('data.login_token');
        $this->postJson('/api/auth/otp/confirm', ['login_token' => $second, 'recovery_code' => 'abcd-ef01'])
            ->assertStatus(422)->assertJsonValidationErrors('recovery_code');
        // The other code still works.
        $this->postJson('/api/auth/otp/confirm', ['login_token' => $second, 'recovery_code' => '2345-6789'])->assertOk();
    }

    public function test_a_totp_code_cannot_be_replayed(): void
    {
        $user = $this->makeUser();
        $user->forceFill(UsersModel::factory()->withTwoFactor()->make()->only(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']))->save();
        $code = $this->totp();

        $this->postJson('/api/auth/otp/confirm', ['login_token' => $this->login()->json('data.login_token'), 'code' => $code])->assertOk();
        $this->postJson('/api/auth/otp/confirm', ['login_token' => $this->login()->json('data.login_token'), 'code' => $code])
            ->assertStatus(422);
    }

    public function test_login_by_email_and_by_phone_in_several_spellings(): void
    {
        $this->makeUser();

        foreach (['zawadi@kilima.example', '+255700054298', '0700 054 298', '0700-054-298', '255700054298', 'zawadi'] as $identifier) {
            $this->login(['username' => $identifier])->assertOk()->assertJsonPath('data.next', 'email_otp');
            Cache::flush();
        }

        $this->login(['username' => '0700056572'])->assertStatus(422);
        $this->login(['username' => '+255700055435'])->assertStatus(422);
    }

    public function test_confirm_works_after_a_phone_login(): void
    {
        $this->makeUser();
        $token = $this->login(['username' => '0700054298'])->json('data.login_token');

        $this->postJson('/api/auth/otp/confirm', ['login_token' => $token, 'code' => '123456'])
            ->assertOk()->assertJsonPath('data.user.username', 'zawadi');
    }

    public function test_trusted_device_skips_the_second_step_and_is_remembered_once(): void
    {
        $user = $this->makeUser();

        $token = $this->login()->json('data.login_token');
        $confirm = $this->postJson('/api/auth/otp/confirm', ['login_token' => $token, 'code' => '123456', 'remember_device' => true])->assertOk();

        $deviceToken = $confirm->json('data.device_token');
        $this->assertNotEmpty($deviceToken);
        $device = TrustedDeviceModel::query()->where('user_id', $user->id)->sole();
        $this->assertSame(hash('sha256', $deviceToken), $device->token_hash);
        $this->assertTrue($device->expires_at->between(now()->addDays(29), now()->addDays(31)));
        // the device learns its own row, so it can mark itself among the trusted devices and keep itself when forgetting the others
        $this->assertSame($device->id, $confirm->json('data.device_id'));
        $this->withHeader('Authorization', 'Bearer '.$confirm->json('data.token'))->getJson('/api/profile/trusted-devices')
            ->assertOk()->assertJsonPath('data.0.id', $device->id);

        $this->travel(2)->days();
        $skip = $this->login(['device_token' => $deviceToken])->assertOk()
            ->assertJsonPath('data.next', 'done')
            ->assertJsonStructure(['data' => ['token', 'expires_at', 'user', 'open_org']]);
        $this->assertArrayNotHasKey('login_token', $skip->json('data'));
        $this->assertTrue($device->fresh()->last_used_at->isToday());
        $this->withHeader('Authorization', 'Bearer '.$skip->json('data.token'))->getJson('/api/profile')->assertOk();

        // Another user's token, or an unknown one, does not skip.
        $this->login(['device_token' => 'not-a-real-token'])->assertJsonPath('data.next', 'email_otp');
    }

    public function test_trusted_device_skips_totp_too_but_not_with_a_wrong_password(): void
    {
        $user = $this->makeUser();
        $user->forceFill(UsersModel::factory()->withTwoFactor()->make()->only(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']))->save();

        $confirm = $this->postJson('/api/auth/otp/confirm', [
            'login_token' => $this->login()->json('data.login_token'), 'code' => $this->totp(), 'remember_device' => true,
        ])->assertOk();
        $deviceToken = $confirm->json('data.device_token');

        $this->login(['device_token' => $deviceToken])->assertOk()->assertJsonPath('data.next', 'done');
        $this->login(['device_token' => $deviceToken, 'password' => 'wrong'])->assertStatus(422);
    }

    public function test_an_expired_trusted_device_does_not_skip(): void
    {
        $user = $this->makeUser();
        TrustedDeviceModel::create([
            'user_id' => $user->id, 'token_hash' => hash('sha256', 'old-device'), 'device_name' => 'Chrome on Linux',
            'ip' => '127.0.0.1', 'last_used_at' => now()->subDays(40), 'expires_at' => now()->subDay(),
        ]);

        $this->login(['device_token' => 'old-device'])->assertOk()->assertJsonPath('data.next', 'email_otp');
    }

    public function test_wrong_password_reports_attempts_left_and_then_locks(): void
    {
        $this->makeUser();
        SettingsModel::withoutGlobalScopes()->where('key', 'max_login_attempts')->update(['value' => '3']);
        SettingsModel::withoutGlobalScopes()->where('key', 'lockout_duration')->update(['value' => '10']);
        SettingsModel::bustCache();

        $this->login(['password' => 'nope'])->assertStatus(422)
            ->assertJsonPath('attempts_left', 2)->assertJsonPath('lockout_minutes', 10)->assertJsonPath('locked', false)
            ->assertJsonValidationErrors('username');
        $this->login(['password' => 'nope'])->assertStatus(422)->assertJsonPath('attempts_left', 1);
        $this->login(['password' => 'nope'])->assertStatus(422)
            ->assertJsonPath('attempts_left', 0)->assertJsonPath('locked', true);

        // Locked: even the right password is refused until the lock runs out.
        $this->travel(5)->minutes();
        $this->login()->assertStatus(422)->assertJsonPath('locked', true)->assertJsonPath('lockout_minutes', 10);

        $this->travel(11)->minutes();
        $this->login()->assertOk();
    }

    public function test_a_successful_login_resets_the_failure_count(): void
    {
        $this->makeUser();

        $this->login(['password' => 'nope'])->assertJsonPath('attempts_left', 4);
        $this->login()->assertOk();
        $this->login(['password' => 'nope'])->assertJsonPath('attempts_left', 4);
    }

    public function test_unknown_users_get_the_same_lockout_payload(): void
    {
        $this->login(['username' => 'nobody', 'password' => 'nope'])->assertStatus(422)
            ->assertJsonPath('attempts_left', 4)->assertJsonPath('lockout_minutes', 15);
    }

    public function test_remember_true_gives_a_30_day_token_and_false_the_session_lifetime(): void
    {
        $this->makeUser();

        $remembered = $this->postJson('/api/auth/otp/confirm', [
            'login_token' => $this->login(['remember' => true])->json('data.login_token'), 'code' => '123456',
        ])->assertOk();
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, strtotime($remembered->json('data.expires_at')), 5);

        // remember defaults to true.
        $default = $this->postJson('/api/auth/otp/confirm', [
            'login_token' => $this->login()->json('data.login_token'), 'code' => '123456',
        ])->assertOk();
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, strtotime($default->json('data.expires_at')), 5);

        $session = $this->postJson('/api/auth/otp/confirm', [
            'login_token' => $this->login(['remember' => false])->json('data.login_token'), 'code' => '123456',
        ])->assertOk();
        $minutes = (int) SettingsModel::getSetting('session_lifetime', 120);
        $this->assertEqualsWithDelta(now()->addMinutes($minutes)->timestamp, strtotime($session->json('data.expires_at')), 5);
    }

    public function test_a_session_token_stops_working_after_the_session_lifetime(): void
    {
        $this->makeUser();
        $token = $this->postJson('/api/auth/otp/confirm', [
            'login_token' => $this->login(['remember' => false])->json('data.login_token'), 'code' => '123456',
        ])->json('data.token');

        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/profile')->assertOk();

        $this->travel((int) SettingsModel::getSetting('session_lifetime', 120) + 1)->minutes();
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/profile')->assertUnauthorized();
    }

    public function test_a_remembered_token_slides_forward_at_most_once_a_day(): void
    {
        $this->makeUser();
        $token = $this->postJson('/api/auth/otp/confirm', [
            'login_token' => $this->login(['remember' => true])->json('data.login_token'), 'code' => '123456',
        ])->json('data.token');
        $record = fn () => PersonalAccessToken::findToken($token);
        $initial = $record()->expires_at->copy();

        // Same day: untouched.
        $this->travel(3)->hours();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/profile')->assertOk();
        $this->assertTrue($record()->expires_at->equalTo($initial));

        // Ten days later it is pushed out to a fresh 30 days.
        $this->travel(10)->days();
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/profile')->assertOk();
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $record()->expires_at->timestamp, 5);
    }

    public function test_a_session_token_does_not_slide(): void
    {
        $this->makeUser();
        $token = $this->postJson('/api/auth/otp/confirm', [
            'login_token' => $this->login(['remember' => false])->json('data.login_token'), 'code' => '123456',
        ])->json('data.token');
        $expires = PersonalAccessToken::findToken($token)->expires_at->copy();

        $this->travel(30)->minutes();
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$token}")->getJson('/api/profile')->assertOk();

        $this->assertTrue(PersonalAccessToken::findToken($token)->expires_at->equalTo($expires));
    }

    public function test_open_org_is_the_last_organization_slug_when_the_user_opted_in_and_is_still_in_it(): void
    {
        $user = $this->makeUser();
        $org = Organizations::find($this->organizationId());
        UserLocationsModel::create([
            'user_id' => $user->id, 'location_id' => $org->id, 'role_id' => RolesModel::DEVELOPER,
            'is_primary' => true, 'roles' => [], 'created_by_id' => UsersModel::SYSTEM,
        ]);
        $confirm = fn () => $this->postJson('/api/auth/otp/confirm', [
            'login_token' => $this->login()->json('data.login_token'), 'code' => '123456',
        ])->assertOk();

        $user->update(['last_organization_id' => $org->id, 'open_last_organization' => false]);
        $this->assertNull($confirm()->json('data.open_org'));

        $user->update(['open_last_organization' => true]);
        $this->assertSame($org->slug, $confirm()->json('data.open_org'));

        // No longer in it: back to the picker.
        UserLocationsModel::query()->where('user_id', $user->id)->delete();
        $this->assertNull($confirm()->json('data.open_org'));
    }

    public function test_two_factor_secrets_are_encrypted_at_rest_and_hidden(): void
    {
        $user = $this->makeUser();
        $user->forceFill(UsersModel::factory()->withTwoFactor()->make()->only(['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at']))->save();

        $raw = \DB::connection($user->getConnectionName())->table('users')->where('id', $user->id)->first();
        $this->assertStringNotContainsString(UsersFactory::TWO_FACTOR_SECRET, $raw->two_factor_secret);
        $this->assertStringNotContainsString('abcd-ef01', $raw->two_factor_recovery_codes);
        $this->assertArrayNotHasKey('two_factor_secret', $user->fresh()->toArray());
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $user->fresh()->toArray());
    }

    public function test_a_user_switched_off_after_the_password_gets_no_session_from_the_code(): void
    {
        $user = $this->makeUser();
        $token = $this->login()->assertOk()->json('data.login_token');
        $user->update(['status_id' => StatusesModel::INACTIVE]);

        $this->postJson('/api/auth/otp/confirm', ['login_token' => $token, 'code' => '123456'])->assertStatus(422);
        $this->assertSame(0, $user->tokens()->count());
    }
}
