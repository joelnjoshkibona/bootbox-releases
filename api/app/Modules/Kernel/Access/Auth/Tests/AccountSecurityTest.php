<?php

namespace App\Modules\Kernel\Access\Auth\Tests;

use App\Modules\Kernel\Access\Auth\ForcePasswordResetModel;
use App\Modules\Kernel\Access\Auth\Mail\SignInAlertMail;
use App\Modules\Kernel\Access\Auth\SignInAlertModel;
use App\Modules\Kernel\Access\Auth\TrustedDeviceModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\OrganizationSettings;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * The user's own sign-in security: setting up and turning off an authenticator app, the trusted devices that skip the
 * second step, the email sent on every sign-in and what its two links undo, and a new password ending other sessions.
 */
class AccountSecurityTest extends TestCase
{
    use WorksInOrganizations;

    private const PASSWORD = 'Old!Passw0rd';

    private function signedInUser(): array
    {
        $org = $this->makeOrganization('Kilima Retail');
        $user = $this->makeUserIn($org, 'editor', [], null, [
            'username' => 'amina', 'email' => 'amina@example.com', 'password' => Hash::make(self::PASSWORD), 'status_id' => StatusesModel::ACTIVE,
        ]);

        return [$user, $this->asUserIn($user, $org)];
    }

    private function trust(UsersModel $user, string $name = 'Chrome on Android'): array
    {
        $token = Str::random(64);
        $device = TrustedDeviceModel::query()->create([
            'user_id' => $user->id, 'token_hash' => TrustedDeviceModel::hash($token), 'device_name' => $name,
            'ip' => '41.59.0.10', 'last_used_at' => now(), 'expires_at' => now()->addDays(30),
        ]);

        return [$token, $device];
    }

    /** Signs in through the trusted-device shortcut and returns the sign-in email's data. */
    private function signInFromTrustedDevice(string $deviceToken): array
    {
        $sent = null;
        $this->postJson('/api/auth/login', ['username' => 'amina', 'password' => self::PASSWORD, 'device_token' => $deviceToken])
            ->assertOk()->assertJsonPath('data.next', 'done');
        Mail::assertSent(SignInAlertMail::class, function (SignInAlertMail $mail) use (&$sent) {
            $sent = $mail->data;

            return $mail->hasTo('amina@example.com');
        });

        return $sent;
    }

    private function linkToken(string $url): string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query['token'];
    }

    public function test_an_authenticator_app_is_set_up_with_its_first_code_and_gives_recovery_codes(): void
    {
        [$user, $headers] = $this->signedInUser();

        $start = $this->postJson('/api/profile/two-factor', [], $headers)->assertOk()->json('data');
        $this->assertStringStartsWith('otpauth://totp/', $start['otpauth_url']);
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $start['qr_svg']);
        $this->assertFalse($user->fresh()->hasTwoFactor(), 'not on until the first code confirms it');

        $this->postJson('/api/profile/two-factor/confirm', ['code' => '000000'], $headers)->assertStatus(422)->assertJsonValidationErrors(['code']);
        $codes = $this->postJson('/api/profile/two-factor/confirm', ['code' => (new Google2FA)->getCurrentOtp($start['secret'])], $headers)
            ->assertOk()->json('data.recovery_codes');

        $this->assertCount(8, $codes);
        $this->assertTrue($user->fresh()->hasTwoFactor());
        $this->postJson('/api/profile/two-factor', [], $headers)->assertStatus(422);
    }

    public function test_new_recovery_codes_and_turning_the_app_off_ask_for_the_password(): void
    {
        [$user, $headers] = $this->signedInUser();
        $user->forceFill(['two_factor_secret' => (new Google2FA)->generateSecretKey(), 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => ['aaaa-bbbb']])->save();

        $this->postJson('/api/profile/two-factor/recovery-codes', ['password' => 'wrong'], $headers)->assertStatus(422)->assertJsonValidationErrors(['password']);
        $codes = $this->postJson('/api/profile/two-factor/recovery-codes', ['password' => self::PASSWORD], $headers)->assertOk()->json('data.recovery_codes');
        $this->assertNotContains('aaaa-bbbb', $codes);

        $this->postJson('/api/profile/two-factor/disable', ['password' => 'wrong'], $headers)->assertStatus(422);
        $this->postJson('/api/profile/two-factor/disable', ['password' => self::PASSWORD], $headers)->assertOk();
        $this->assertFalse($user->fresh()->hasTwoFactor(), 'sign-in goes back to the emailed code');
    }

    public function test_the_profile_says_whether_the_organization_requires_two_step_verification_for_every_user(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $viewer = $this->makeUserIn($org, 'viewer');
        $headers = $this->asUserIn($viewer, $org);
        $this->getJson('/api/profile', $headers)->assertOk()->assertJsonPath('data.require_2fa', false);

        // the Owner switches it on in Settings; a Viewer, who may not read Settings, still learns it from the profile
        CurrentOrganization::instance()->run($org->id, fn () => OrganizationSettings::put('require_2fa', 'true'));
        $this->getJson('/api/profile', $headers)->assertOk()->assertJsonPath('data.require_2fa', true);

        // and while it is required, the app cannot be switched off
        $viewer->forceFill(['password' => self::PASSWORD, 'two_factor_secret' => (new Google2FA)->generateSecretKey(), 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => ['aaaa-bbbb']])->save();
        $this->app['auth']->forgetGuards(); // the next request reads the user again, as a new one would
        $this->postJson('/api/profile/two-factor/disable', ['password' => self::PASSWORD], $headers)->assertStatus(422)->assertJsonValidationErrors(['two_factor']);
        $this->assertTrue($viewer->fresh()->hasTwoFactor());
    }

    public function test_trusted_devices_are_listed_and_forgotten_one_or_all_and_only_the_users_own(): void
    {
        [$user, $headers] = $this->signedInUser();
        [, $phone] = $this->trust($user, 'Chrome on Android');
        $this->trust($user, 'Safari on macOS');
        $someoneElse = $this->trust(UsersModel::factory()->create())[1];

        $this->assertEqualsCanonicalizing(['Chrome on Android', 'Safari on macOS'], array_column($this->getJson('/api/profile/trusted-devices', $headers)->assertOk()->json('data'), 'device_name'));

        $this->deleteJson("/api/profile/trusted-devices/{$phone->id}", [], $headers)->assertOk();
        $this->deleteJson("/api/profile/trusted-devices/{$someoneElse->id}", [], $headers)->assertOk()->assertJsonPath('data.forgotten', 0);
        $this->assertSame(['Safari on macOS'], array_column($this->getJson('/api/profile/trusted-devices', $headers)->json('data'), 'device_name'));

        $this->deleteJson('/api/profile/trusted-devices', [], $headers)->assertOk();
        $this->assertSame([], $this->getJson('/api/profile/trusted-devices', $headers)->json('data'));
        $this->assertNotNull($someoneElse->fresh());
    }

    public function test_every_sign_in_is_emailed_and_its_link_signs_that_device_out_once(): void
    {
        Mail::fake();
        [$user] = $this->signedInUser();
        [$deviceToken, $device] = $this->trust($user);

        $data = $this->signInFromTrustedDevice($deviceToken);
        $this->assertTrue($data['trusted']);
        $this->assertSame('41.59.0.10', $device->ip);
        $alert = SignInAlertModel::query()->where('user_id', $user->id)->sole();
        $this->assertSame($device->id, $alert->trusted_device_id);
        $this->assertTrue($user->tokens()->whereKey($alert->access_token_id)->exists());

        $token = $this->linkToken($data['sign_out_url']);
        $this->postJson('/api/auth/sign-in-alert', ['token' => $token])->assertOk()
            ->assertJsonPath('data.state', 'valid')->assertJsonPath('data.trusted', true);
        $this->postJson('/api/auth/sign-in-alert/act', ['token' => $token, 'action' => 'sign_out'])->assertOk();

        $this->assertFalse($user->tokens()->whereKey($alert->access_token_id)->exists(), 'that sign-in is ended');
        $this->assertNull($device->fresh(), 'its device is forgotten');
        $this->assertSame((int) StatusesModel::ACTIVE, (int) $user->fresh()->status_id, 'nothing else changes');
        $this->postJson('/api/auth/sign-in-alert', ['token' => $token])->assertJsonPath('data.state', 'used');
        $this->postJson('/api/auth/sign-in-alert/act', ['token' => $token, 'action' => 'not_me'])->assertStatus(422);
        $this->postJson('/api/auth/sign-in-alert', ['token' => 'nope'])->assertExactJson(['status' => true, 'code' => 200, 'message' => 'Success', 'data' => ['state' => 'invalid']]);
    }

    public function test_it_wasnt_me_signs_out_everywhere_forgets_every_device_and_asks_for_a_new_password(): void
    {
        Mail::fake();
        [$user, $headers] = $this->signedInUser();
        [$deviceToken] = $this->trust($user);
        $this->trust($user, 'Safari on macOS');
        $data = $this->signInFromTrustedDevice($deviceToken);

        $this->postJson('/api/auth/sign-in-alert/act', ['token' => $this->linkToken($data['not_me_url']), 'action' => 'not_me'])->assertOk();

        $user->refresh();
        $this->assertSame(0, $user->tokens()->count(), 'every session ended, this test\'s own included');
        $this->assertSame(0, TrustedDeviceModel::query()->where('user_id', $user->id)->count());
        $this->assertSame((int) StatusesModel::PENDING, (int) $user->status_id);
        $this->assertNull($user->password_set_at);
        $this->assertTrue(ForcePasswordResetModel::query()->where('user_id', $user->id)->whereNull('consumed_at')->exists(), 'a link to set a new password is on its way');
    }

    public function test_an_expired_link_no_longer_acts(): void
    {
        Mail::fake();
        [$user] = $this->signedInUser();
        [$deviceToken] = $this->trust($user);
        $token = $this->linkToken($this->signInFromTrustedDevice($deviceToken)['sign_out_url']);

        $this->travel(SignInAlertModel::LIFETIME_DAYS + 1)->days();
        $this->postJson('/api/auth/sign-in-alert', ['token' => $token])->assertJsonPath('data.state', 'expired');
        $this->postJson('/api/auth/sign-in-alert/act', ['token' => $token, 'action' => 'sign_out'])->assertStatus(422);
    }

    public function test_a_new_password_ends_every_other_session(): void
    {
        [$user, $headers] = $this->signedInUser();
        $other = $user->createToken('another browser');

        $this->putJson('/api/profile/password', ['current_password' => self::PASSWORD, 'password' => 'Longer!Passw0rd', 'password_confirmation' => 'Longer!Passw0rd'], $headers)->assertOk();

        $this->assertNull($user->tokens()->whereKey($other->accessToken->id)->first(), 'the other browser is signed out');
        $this->assertSame(1, $user->tokens()->count(), 'this one stays signed in');
    }
}
