<?php

namespace App\Modules\Kernel\Access\Auth\Tests;

use App\Modules\Kernel\Users\Users\UsersFactory;
use Database\Seeders\DemoSeeder;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * The whole way in, as the web and phone apps walk it, on the demo organization: sign in with an email, the
 * authenticator step, the organization picker, entering the organization, then a page inside it.
 */
class SignInRoundTripTest extends TestCase
{
    public function test_sign_in_two_step_pick_an_organization_and_open_a_page_inside_it(): void
    {
        $this->seed(DemoSeeder::class);

        $login = $this->postJson('/api/auth/login', ['username' => 'amina.juma@kilimaretail.example', 'password' => DemoSeeder::PASSWORD])
            ->assertOk()->assertJsonPath('data.next', 'totp');

        $code = (new Google2FA)->getCurrentOtp(UsersFactory::TWO_FACTOR_SECRET);
        $token = $this->postJson('/api/auth/otp/confirm', ['login_token' => $login->json('data.login_token'), 'code' => $code])
            ->assertOk()->json('data.token');
        $this->assertNotEmpty($token);
        $bearer = ['Authorization' => 'Bearer '.$token];

        $mine = $this->getJson('/api/organizations/mine', $bearer)->assertOk()->json('data');
        $kilima = collect($mine)->firstWhere('slug', DemoSeeder::ORGANIZATION);
        $this->assertNotNull($kilima, 'the picker lists the organization she belongs to');

        $this->postJson('/api/organizations/enter', ['slug' => DemoSeeder::ORGANIZATION], $bearer)->assertOk();

        $inside = $bearer + ['X-Organization' => DemoSeeder::ORGANIZATION];
        $this->getJson('/api/profile', $inside)->assertOk()->assertJsonPath('data.email', 'amina.juma@kilimaretail.example');
        $this->getJson('/api/users/list', $inside)->assertOk();
        $this->getJson('/api/menus/mine', $inside)->assertOk();

        $this->postJson('/api/auth/logout', [], $bearer)->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson('/api/profile', $bearer)->assertUnauthorized();
    }
}
