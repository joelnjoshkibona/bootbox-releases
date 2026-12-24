<?php

namespace App\Modules\Kernel\Access\Auth\Tests;

use App\Modules\Kernel\Access\Auth\ForcePasswordResetModel;
use App\Modules\Kernel\Access\Auth\OTPModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\System\Settings\SettingsModel;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * Every way a user sets a password (changing it, resetting a forgotten one with a code, a reset link an admin sent) is
 * checked against the Minimum Password Length setting, records when it was set, and the Profile page asks for that
 * length.
 */
class PasswordPolicyTest extends TestCase
{
    use WorksInOrganizations;

    private function minLength(string $value): void
    {
        SettingsModel::withoutGlobalScopes()->where('key', 'password_min_length')->update(['value' => $value]);
        SettingsModel::bustCache();
    }

    public function test_changing_a_password_asks_for_the_length_in_settings(): void
    {
        $this->minLength('12');
        $org = $this->makeOrganization('Kilima Retail');
        $user = $this->makeUserIn($org, 'editor', [], null, ['password' => Hash::make('Old!Passw0rd')]);
        $headers = $this->asUserIn($user, $org);

        $this->getJson('/api/profile', $headers)->assertOk()->assertJsonPath('data.password_min_length', 12);
        $this->putJson('/api/profile/password', ['current_password' => 'Old!Passw0rd', 'password' => 'Short!Pas1', 'password_confirmation' => 'Short!Pas1'], $headers)
            ->assertStatus(422)->assertJsonValidationErrors(['password']); // 10 characters
        $this->putJson('/api/profile/password', ['current_password' => 'Old!Passw0rd', 'password' => 'Longer!Passw0rd', 'password_confirmation' => 'Longer!Passw0rd'], $headers)
            ->assertOk(); // 15 characters
        $this->assertTrue(Hash::check('Longer!Passw0rd', $user->fresh()->password));
        $this->assertNotNull($user->fresh()->password_set_at);
    }

    public function test_a_forgotten_password_is_reset_with_its_code(): void
    {
        $this->minLength('12');
        $org = $this->makeOrganization('Kilima Retail');
        $user = $this->makeUserIn($org, 'editor', [], null, ['email' => 'rehema@example.com', 'status_id' => StatusesModel::ACTIVE, 'password_set_at' => null]);
        OTPModel::query()->create(['id' => (string) Str::uuid(), 'user_id' => $user->id, 'code' => Hash::make('123456'), 'type' => 'reset_password', 'channel' => 'email', 'expires_at' => now()->addMinutes(10)]);
        $send = fn (string $password) => $this->postJson('/api/auth/reset-password', ['recovery_identifier' => 'rehema@example.com', 'code' => '123456', 'password' => $password, 'password_confirmation' => $password]);

        $send('Short!Pas1')->assertStatus(422)->assertJsonValidationErrors(['password']);
        $send('Longer!Passw0rd')->assertOk();
        $this->assertTrue(Hash::check('Longer!Passw0rd', $user->fresh()->password));
        $this->assertNotNull($user->fresh()->password_set_at);
    }

    public function test_forgot_password_sends_a_code_that_resets_the_password(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $user = $this->makeUserIn($org, 'editor', [], null, ['email' => 'rehema@example.com', 'status_id' => StatusesModel::ACTIVE]);
        $this->minLength('10');

        // the answer is the same for an account and for no account, and carries the rule the reset screen shows
        $known = $this->postJson('/api/auth/forgot-password', ['channel' => 'email', 'recovery_identifier' => 'rehema@example.com'])->assertOk();
        $unknown = $this->postJson('/api/auth/forgot-password', ['channel' => 'email', 'recovery_identifier' => 'nobody@example.com'])->assertOk();
        $known->assertJsonPath('data.password_min_length', 10)->assertJsonPath('data.code_length', 6);
        $this->assertSame(array_keys($known->json('data')), array_keys($unknown->json('data')));

        $otp = OTPModel::query()->where('user_id', $user->id)->where('type', 'reset_password')->latest()->first();
        $this->assertNotNull($otp);
        $otp->update(['code' => Hash::make('654321')]);  // the code that went out (the plain one is never stored)
        $reset = fn (string $code) => $this->postJson('/api/auth/reset-password', ['recovery_identifier' => 'rehema@example.com', 'code' => $code, 'password' => 'Longer!Passw0rd', 'password_confirmation' => 'Longer!Passw0rd']);

        $reset('111111')->assertStatus(422)->assertJsonValidationErrors(['code']);
        $reset('654321')->assertOk();
        $this->assertTrue(Hash::check('Longer!Passw0rd', $user->fresh()->password));
        $reset('654321')->assertStatus(422)->assertJsonValidationErrors(['code']);  // a code works once
    }

    public function test_a_reset_link_from_an_admin_sets_the_password(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $user = $this->makeUserIn($org, 'editor');
        $token = Str::random(64);
        ForcePasswordResetModel::query()->create(['user_id' => $user->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay(), 'created_by_id' => $user->id]);

        $this->postJson('/api/auth/new-password', ['token' => $token, 'password' => 'Longer!Passw0rd', 'password_confirmation' => 'Longer!Passw0rd'])->assertOk();
        $this->assertTrue(Hash::check('Longer!Passw0rd', $user->fresh()->password));
        $this->assertSame((int) StatusesModel::ACTIVE, (int) $user->fresh()->status_id);
    }

    public function test_a_setting_outside_its_bounds_is_brought_back_inside(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $headers = $this->asUserIn($this->makeUserIn($org, 'editor'), $org);

        $this->minLength('2');
        $this->getJson('/api/profile', $headers)->assertJsonPath('data.password_min_length', 6);
        $this->minLength('99');
        $this->getJson('/api/profile', $headers)->assertJsonPath('data.password_min_length', 32);
    }
}
