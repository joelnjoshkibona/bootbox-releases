<?php

namespace App\Modules\Kernel\Access\Auth\Tests;

use App\Modules\Kernel\Access\Auth\Services\Auth\LoginService;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Fields a product adds to the sign-in form arrive as `extra`: the platform checks nothing of them, and a product binds
 * its own LoginService to refuse a sign-in by them (a shift code, a till number), after the password is right.
 */
class SignInFieldsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.env' => 'local']);
        UsersModel::factory()->create(['username' => 'zawadi', 'email' => 'zawadi@kilima.example', 'password' => 'secret-pass']);
    }

    public function test_the_platform_takes_added_fields_and_checks_nothing(): void
    {
        $this->postJson('/api/auth/login', ['username' => 'zawadi', 'password' => 'secret-pass', 'extra' => ['till' => '7']])->assertOk();
        $this->postJson('/api/auth/login', ['username' => 'zawadi', 'password' => 'secret-pass', 'extra' => 'not a list'])->assertStatus(422);
    }

    public function test_a_product_refuses_a_sign_in_by_an_added_field(): void
    {
        $this->app->bind(LoginService::class, TillLoginService::class);

        $this->postJson('/api/auth/login', ['username' => 'zawadi', 'password' => 'secret-pass', 'extra' => ['till' => '9']])
            ->assertStatus(422)->assertJsonValidationErrors('till');
        $this->postJson('/api/auth/login', ['username' => 'zawadi', 'password' => 'secret-pass', 'extra' => ['till' => '7']])->assertOk();
        // a wrong password is refused before the product's check, as always
        $this->postJson('/api/auth/login', ['username' => 'zawadi', 'password' => 'wrong', 'extra' => ['till' => '7']])->assertJsonValidationErrors('username');
    }
}

class TillLoginService extends LoginService
{
    protected function checkExtra(UsersModel $user, array $extra): void
    {
        if (($extra['till'] ?? null) !== '7') {
            throw ValidationException::withMessages(['till' => ['This till is not yours.']]);
        }
    }
}
