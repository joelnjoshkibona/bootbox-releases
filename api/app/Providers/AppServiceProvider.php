<?php

namespace App\Providers;

use App\Modules\Kernel\Users\Users\UsersModel;
use App\Modules\Kernel\Users\Users\UsersObserver;
use App\Platform\Support\JsonTranslationLoader;
use App\Platform\Support\Words;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(Words::class, fn ($app) => new Words($app->langPath()));
        $this->app->extend('translation.loader', function ($loader, $app) {
            return new JsonTranslationLoader(
                $app['files'],
                $app->langPath(),
                $app->make(Words::class),
            );
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        UsersModel::observe(UsersObserver::class);
    }
}
