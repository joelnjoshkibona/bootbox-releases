<?php

namespace App\Modules\Kernel\Access\Auth\Tests;

use App\Modules\Kernel\Access\Auth\OTPModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** "Resend code" on the sign-in's second step sends only its login_token (web and phone apps); it must work. */
class ResendOtpTest extends TestCase
{
    private function signIn(): array
    {
        $user = UsersModel::factory()->create(['username' => 'resend.'.uniqid(), 'password' => Hash::make('Secret-123!')]);
        $token = $this->postJson('/api/auth/login', ['username' => $user->username, 'password' => 'Secret-123!'])->assertOk()->json('data.login_token');
        $this->assertNotEmpty($token, 'an email-code user gets a login_token');

        return [$user, $token];
    }

    public function test_resend_with_only_the_login_token_sends_a_new_code(): void
    {
        [$user, $token] = $this->signIn();
        $before = OTPModel::query()->where('user_id', $user->id)->count();

        $this->postJson('/api/auth/otp/resend', ['login_token' => $token])->assertOk();

        $this->assertSame($before + 1, OTPModel::query()->where('user_id', $user->id)->count());
    }

    public function test_an_unknown_token_or_another_account_is_still_refused(): void
    {
        [, $token] = $this->signIn();

        $this->postJson('/api/auth/otp/resend', ['login_token' => 'not-a-real-token'])->assertStatus(422)->assertJsonValidationErrors('login_token');
        $this->postJson('/api/auth/otp/resend', ['login_token' => $token, 'identifier' => 'someone.else'])->assertStatus(422)->assertJsonValidationErrors('login_token');
    }
}
