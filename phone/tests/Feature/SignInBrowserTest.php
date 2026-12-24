<?php

namespace Tests\Feature;

use App\Providers\NativeServiceProvider;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Native\Mobile\Facades\Browser;
use Native\Mobile\Providers\BrowserServiceProvider;
use Tests\TestCase;

/** A sign-in method opens in the system's sign-in browser, at the API's address for it and nowhere else. */
class SignInBrowserTest extends TestCase
{
    public function test_it_opens_the_api_address_of_the_method_started_on_the_phone(): void
    {
        config(['local.api_url' => 'https://api.example.com/api/']);
        Browser::shouldReceive('auth')->once()->with('https://api.example.com/api/auth/google/redirect?from=phone&redirect=%2Fkilima-retail')->andReturn(true);

        $this->postJson('/app/sign-in', ['method' => 'google', 'redirect' => '/kilima-retail'])->assertOk()->assertJson(['opened' => true]);
    }

    public function test_the_interface_reaches_it_without_a_session_token(): void
    {
        // the web view's fetch carries no CSRF token: without the exception the app's server answers 419 and no browser
        // opens (tests skip CSRF checks, so the exception list itself is checked)
        $csrf = app(ValidateCsrfToken::class);
        $excepted = (new \ReflectionMethod($csrf, 'inExceptArray'))->invoke($csrf, Request::create('/app/sign-in', 'POST'));
        $this->assertTrue($excepted);
    }

    public function test_the_app_carries_the_system_browser(): void
    {
        // Browser::auth is NativePHP's browser plugin: without it in the build, the tap opens nothing
        $this->assertContains(BrowserServiceProvider::class, (new NativeServiceProvider(app()))->plugins());
    }

    public function test_it_opens_nothing_but_a_method_of_the_api(): void
    {
        config(['local.api_url' => 'https://api.example.com/api']);
        Browser::shouldReceive('auth')->never();

        $this->postJson('/app/sign-in', ['method' => 'https://evil.example'])->assertStatus(422);
        $this->postJson('/app/sign-in', ['method' => 'google', 'redirect' => '//evil.example'])->assertStatus(422);
        config(['local.api_url' => '']);
        $this->postJson('/app/sign-in', ['method' => 'google'])->assertStatus(503);
    }
}
