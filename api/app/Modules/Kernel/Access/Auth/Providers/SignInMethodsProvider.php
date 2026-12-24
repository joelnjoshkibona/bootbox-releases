<?php

namespace App\Modules\Kernel\Access\Auth\Providers;

use App\Modules\Kernel\Access\Auth\SignIn\GoogleSignIn;
use App\Modules\Kernel\Access\Auth\SignIn\SignInMethods;
use Illuminate\Support\ServiceProvider;

/** The platform's own sign-in methods; a product's module tags its own with SignInMethods::TAG the same way. */
class SignInMethodsProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag([GoogleSignIn::class], SignInMethods::TAG);
    }
}
