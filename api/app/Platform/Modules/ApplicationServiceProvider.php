<?php

namespace App\Platform\Modules;

use App\Modules\Kernel\Access\Auth\Contracts\DelegatedRights;
use App\Modules\Kernel\Access\Auth\Contracts\NoDelegatedRights;
use App\Modules\Kernel\Access\Auth\Contracts\NoPreviewedAccess;
use App\Modules\Kernel\Access\Auth\Contracts\PreviewedAccess;
use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Rules\OrganizationRules;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\System\Queue\Listeners\QueueHistoryListener;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\Contracts\Invitations;
use App\Modules\Kernel\Users\Users\Contracts\NoInvitations;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Actions\ActionApprovals;
use App\Platform\Actions\NoActionApprovals;
use App\Platform\Console\MakeModuleCommand;
use App\Platform\Console\MigrateMultipleCommand;
use App\Platform\Console\UpdateGeoIpDatabaseCommand;
use App\Platform\Support\LangPaths;
use App\Platform\Support\Sms\FakeSmsGateway;
use App\Platform\Support\Sms\LogSmsGateway;
use App\Platform\Support\Sms\NjiwaSmsGateway;
use App\Platform\Support\Sms\SmsGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class ApplicationServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->overrideConfigs();
        $this->mergeModuleConfigs();
        // a module's words sit in its own Lang/{locale}/ (LangPaths), read like lang/'s
        $this->callAfterResolving('translation.loader', function ($loader) {
            foreach (array_slice(LangPaths::all(), 1) as $path) {
                $loader->addPath($path);
            }
        });

        // the request's organization; scoped, so it resets per request and per queue job.
        $this->app->scoped(CurrentOrganization::class);

        // an admin previewing a role: nobody, unless a feature binds its own (View as); scoped like the organization
        $this->app->scoped(PreviewedAccess::class, NoPreviewedAccess::class);
        // a declared action that waits for an approval: none, unless a feature binds its own (Approvals)
        $this->app->bind(ActionApprovals::class, NoActionApprovals::class);
        // how a new user joins: nothing is sent, unless a feature binds its own (Invitations)
        $this->app->bind(Invitations::class, NoInvitations::class);
        // rights held on someone else's behalf: none, unless a feature binds its own (Approvals' acting as)
        $this->app->scoped(DelegatedRights::class, NoDelegatedRights::class);

        // the SMS gateway (one per process, so the tests' fake keeps what it recorded).
        $this->app->singleton(SmsGateway::class, fn () => match (config('services.sms.driver')) {
            'fake' => new FakeSmsGateway,
            'njiwa' => new NjiwaSmsGateway(config('services.sms.njiwa.base_url'), config('services.sms.njiwa.api_key')),
            default => new LogSmsGateway,
        });
    }

    /**
     * A module's configuration sits in its own Config/<name>.php, read as config('<name>.…'), switched on or not (its
     * code may be read while it is off). A file of the same name in config/ wins, key by key: a product changes a
     * module's setting there without editing the module.
     */
    protected function mergeModuleConfigs(): void
    {
        foreach (ModuleRegistry::all() as $module) {
            foreach (glob($module['dir'].'/Config/*.php') ?: [] as $file) {
                $this->mergeConfigFrom($file, basename($file, '.php'));
            }
        }
    }

    protected function overrideConfigs(): void
    {
        // A cached configuration already holds these; reading them again would find no .env (Laravel does not load it then).
        if ($this->app->configurationIsCached()) {
            return;
        }

        $configs = require app_path('Platform/config.php');

        foreach ($configs as $key => $value) {
            Config::set($key, $value);
        }

    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->registerModules();

        if ($this->app->runningInConsole()) {
            // Platform commands; each module's Commands/ are registered by registerModules().
            $this->commands([
                MigrateMultipleCommand::class,
                UpdateGeoIpDatabaseCommand::class,
                MakeModuleCommand::class,
            ]);
        }

        // RateLimiter
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('auth', function (Request $request) {
            return Limit::perMinute((int) config('auth.limits.sign_ins_per_minute', 5))->by($request->ip());
        });

        RateLimiter::for('otp', function (Request $request) {
            return Limit::perMinute((int) config('auth.limits.codes_per_minute', 3))->by($request->ip());
        });

        // a user starts at most 5 organizations an hour.
        RateLimiter::for('organizations-create', function (Request $request) {
            return Limit::perHour(5)->by($request->user()?->id ?: $request->ip());
        });

        // Queue history listeners — bridge Redis (ephemeral) to persistent DB tracking
        $this->registerQueueHistoryListeners();

        // Register Gates for permission checks and users access
        $this->registerGates();
        $this->bustEffectivePermissionsOnChange();

        // exists_in_org / unique_in_org validation rules for organization-scoped tables.
        OrganizationRules::register();

    }

    /**
     * modules load themselves. Every enabled app/Modules/{Tier}/{Group}/{Module}/module.json brings, from its own folder:
     * Migrations/, Routes/api.php (under /api with the api middleware), Routes/web.php, Views/ (as the
     * view namespace of its lower-case key), Commands/*Command classes and Providers/*Provider classes.
     * A module marked "production": false is left out in production.
     */
    protected function registerModules(): void
    {
        // Every module's tables exist, switched on or not: turning a module on later needs no migration step,
        // and core code that reads its tables keeps working while it is off.
        foreach (ModuleRegistry::all() as $module) {
            if (is_dir($module['dir'].'/Migrations')) {
                $this->loadMigrationsFrom($module['dir'].'/Migrations');
            }
        }

        foreach (ModuleRegistry::enabled() as $key => $module) {
            if (($module['manifest']['production'] ?? true) === false && $this->app->isProduction()) {
                continue;
            }
            $dir = $module['dir'];

            if (is_dir($dir.'/Views')) {
                View::addNamespace(strtolower($key), $dir.'/Views');
            }

            if (file_exists($dir.'/Routes/api.php')) {
                Route::group(['prefix' => 'api', 'middleware' => ['api']], fn () => require $dir.'/Routes/api.php');
            }

            if (file_exists($dir.'/Routes/web.php')) {
                Route::group(['middleware' => ['web']], fn () => require $dir.'/Routes/web.php');
            }

            foreach ($this->classesIn($module, 'Providers') as $provider) {
                $this->app->register($provider);
            }

            if ($this->app->runningInConsole()) {
                $this->commands($this->classesIn($module, 'Commands', Command::class));
            }
        }

        // the child tabs the modules declare on their parents (tab_on), on their own controllers
        ChildRoutes::register();
        // the actions the modules declare, on the platform's action controller
        ActionRoutes::register();
        // the fields a module's create form may be opened with fixed (form_context): the check before it opens, and on save
        FormRoutes::register();
    }

    /** @return list<class-string> the classes in one of a module's folders (optionally of one parent class) */
    protected function classesIn(array $module, string $folder, ?string $parent = null): array
    {
        $out = [];
        foreach (glob($module['dir'].'/'.$folder.'/*.php') ?: [] as $file) {
            $class = $module['namespace'].'\\'.$folder.'\\'.basename($file, '.php');
            if (class_exists($class) && (! $parent || is_subclass_of($class, $parent)) && ! (new \ReflectionClass($class))->isAbstract()) {
                $out[] = $class;
            }
        }

        return $out;
    }

    protected function registerGates()
    {
        // Define a gate for any permission
        Gate::define('permission', function (UsersModel $user, string $permission) {
            // (a feature narrows or answers it first with Gate::before: an API key's scope, a previewed role)
            // Location context comes ONLY from the X-Location-Id header,
            // NOT from request body/query params (those may be form data fields)
            $locationId = request()->header('X-Location-Id');
            $locationId = $locationId ? (int) $locationId : null;

            // one cached service answers for the gate, the profile, the menus and View as.
            return EffectivePermissionService::instance()->allows($user, $permission, $locationId);
        });
    }

    /**
     * the effective-permission cache is versioned; every change to one of its inputs raises
     * the version. Mass updates that skip model events call app(EffectivePermissionService::class)->bump().
     */
    protected function bustEffectivePermissionsOnChange(): void
    {
        // Nothing is returned: a listener that answers false stops the event, and a product's own listener after it is never called.
        $bump = function (): void {
            app(EffectivePermissionService::class)->bump();
        };
        $changed = fn (array $columns) => function ($model) use ($columns, $bump): void {
            if ($model->wasRecentlyCreated || $model->wasChanged($columns)) {
                $bump();
            }
        };

        RolesModel::saved($changed(['permissions', 'status_id', 'deleted_at', 'organization_id']));
        UserLocationsModel::saved($changed(['role_id', 'roles', 'granted_permissions', 'denied_permissions', 'is_primary', 'location_id', 'deleted_at', 'user_id']));
        PermissionsModel::saved($changed(['name', 'deleted_at']));
        LocationsModel::saved($changed(['parent_id', 'organization_id', 'deleted_at']));

        foreach ([RolesModel::class, UserLocationsModel::class, PermissionsModel::class, LocationsModel::class] as $model) {
            $model::deleted($bump);
            if (method_exists($model, 'restored')) {
                $model::restored($bump);
            }
        }
    }

    /**
     * Register queue lifecycle event listeners.
     *
     * These write job history to queue_job_runs / queue_job_logs so the
     * Queue Manager dashboard retains full audit history even though Redis
     * itself is ephemeral. Mirrors what PriorityDatabaseQueue did inline.
     */
    protected function registerQueueHistoryListeners(): void
    {
        Event::listen(JobQueued::class, [QueueHistoryListener::class, 'handleJobQueued']);
        Event::listen(JobProcessing::class, [QueueHistoryListener::class, 'handleJobProcessing']);
        Event::listen(JobProcessed::class, [QueueHistoryListener::class, 'handleJobProcessed']);
        Event::listen(JobFailed::class, [QueueHistoryListener::class, 'handleJobFailed']);
    }
}
