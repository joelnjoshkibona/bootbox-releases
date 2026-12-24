<?php

namespace App\Modules\Custom\Work\Scenarios\Providers;

use App\Modules\Custom\Work\Scenarios\Channels\ChatChannel;
use App\Modules\Custom\Work\Scenarios\Services\ScenariosLoginService;
use App\Modules\Custom\Work\Scenarios\Services\ScenariosPasswordPolicy;
use App\Modules\Custom\Work\Scenarios\Services\ScenariosUsersListService;
use App\Modules\Custom\Work\Scenarios\Services\ScenariosUsersViewService;
use App\Modules\Custom\Work\Scenarios\SignIn\ExampleIdSignIn;
use App\Modules\Kernel\Access\Auth\Services\Auth\LoginService;
use App\Modules\Kernel\Access\Auth\Services\Password\PasswordPolicy;
use App\Modules\Kernel\Access\Auth\SignIn\SignInMethods;
use App\Modules\Kernel\Messages\Notifications\Channels\NotificationChannels;
use App\Modules\Kernel\Organizations\Organizations\Events\OrganizationCreated;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\Users\Users\Services\UsersListService;
use App\Modules\Kernel\Users\Users\Services\UsersViewService;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Every change this example product makes to the platform, from its own module: classes bound in place of the
 * platform's, a channel and a sign-in method tagged, events listened to, and a limit on one of the platform's routes.
 * Nothing in Kernel or Core is edited.
 */
class ScenariosServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PasswordPolicy::class, ScenariosPasswordPolicy::class);
        $this->app->bind(LoginService::class, ScenariosLoginService::class);
        $this->app->bind(UsersViewService::class, ScenariosUsersViewService::class);
        $this->app->bind(UsersListService::class, ScenariosUsersListService::class);
        $this->app->tag([ChatChannel::class], NotificationChannels::TAG);
        $this->app->tag([ExampleIdSignIn::class], SignInMethods::TAG);

        // a disk of its own for files: MEDIA_DISK=gate-files in the API's .env keeps Media's files there (an S3 bucket
        // in production; this example keeps them under storage/app/gate-files)
        config(['filesystems.disks.gate-files' => config('filesystems.disks.gate-files') ?? ['driver' => 'local', 'root' => storage_path('app/gate-files'), 'throw' => false]]);
    }

    public function boot(): void
    {
        // a new user gets the next badge number when none was given
        UsersModel::created(function (UsersModel $user) {
            if ($user->badge_number === null && $user->id > UsersModel::DEVELOPER) {
                $user->forceFill(['badge_number' => 'B-'.str_pad((string) $user->id, 4, '0', STR_PAD_LEFT)])->saveQuietly();
            }
        });

        // a new organization starts with its own Gate location type
        Event::listen(OrganizationCreated::class, function (OrganizationCreated $event) {
            LocationTypesModel::query()->firstOrCreate(
                ['organization_id' => $event->organization->organization_id ?? $event->organization->id, 'code' => 'GATE'],
                ['name' => 'GATE', 'color' => 'amber', 'created_by_id' => UsersModel::SYSTEM],
            );
        });

        // exporting the users list is limited to three a minute per user
        RateLimiter::for('scenarios-users-export', fn (Request $request) => Limit::perMinute(3)->by((string) ($request->user()?->id ?? $request->ip())));
        $this->app->booted(function () {
            foreach (Route::getRoutes() as $route) {
                if ($route->uri() === 'api/users/list/export') {
                    $route->middleware('throttle:scenarios-users-export');
                }
            }
        });
    }
}
