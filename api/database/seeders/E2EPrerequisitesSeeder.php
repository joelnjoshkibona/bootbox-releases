<?php

namespace Database\Seeders;

use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Playwright e2e specs drive the real UI, not factories — unlike the
 * generated PHPUnit suite (RelatedModel::factory()->create()->id, see
 * FactoryGenerator), a spec that needs another module's row has no way to
 * create it itself. Left unseeded, a spec that sorts alphabetically before
 * its prerequisite module (or whose prerequisite gets deleted by that
 * module's own cleanup step) fails on a fresh database — not a bug in the
 * spec, a missing fixture.
 *
 * Generic by design, NOT hand-maintained per project: discovers every
 * *Factory.php under app/Modules/ (every module ships one — see
 * FactoryGenerator's own docblock), and for any whose table is still empty
 * after the normal --seed run creates exactly one row via that module's own
 * Factory. Every Core/kernel module (Statuses, Users, Locations, ...) is
 * already non-empty after SystemSeeder runs, so this naturally only ever
 * touches project-specific business modules — no exclude-list to maintain
 * as new modules get added. Laravel's nested-factory auto-cascade handles
 * FK dependencies (a factory requiring another model creates it inline), so
 * seeding order here doesn't matter.
 *
 * Deliberately NOT wired into DatabaseSeeder — run explicitly before an e2e
 * pass, against the dedicated e2e database (see BACKEND/.env.e2e):
 *
 *   APP_ENV=e2e php artisan db:migrate --fresh --seed
 *   APP_ENV=e2e php artisan db:seed --class=E2EPrerequisitesSeeder
 */
class E2EPrerequisitesSeeder extends Seeder
{
    /**
     * Model FQCNs to skip even if their table is empty — for a module whose
     * factory is unsafe or meaningless to invoke blindly (e.g. one with a
     * real side effect like sending an email/webhook). Empty by default;
     * the empty-table check already keeps this list from needing routine
     * maintenance.
     *
     * @var array<class-string>
     */
    protected array $skip = [];

    public function run(): void
    {
        $seeded = 0;

        foreach (File::allFiles(app_path('Modules')) as $file) {
            if (! Str::endsWith($file->getFilename(), 'Factory.php')) {
                continue;
            }

            $factoryClass = $this->classFromPath($file->getPathname());
            if (! $factoryClass || ! class_exists($factoryClass)) {
                continue;
            }

            $modelClass = $this->resolveModelClass($factoryClass);
            if (! $modelClass || ! class_exists($modelClass) || in_array($modelClass, $this->skip, true)) {
                continue;
            }

            try {
                if ($modelClass::query()->exists()) {
                    continue; // already has data — Core module seeded by SystemSeeder, or a prior run
                }
            } catch (\Throwable $e) {
                continue; // table not migrated in this project — skip silently
            }

            try {
                $modelClass::factory()->create();
                $seeded++;
                $this->command?->line("  seeded 1 {$modelClass} row");
            } catch (\Throwable $e) {
                $this->command?->warn("  skipped {$modelClass}: {$e->getMessage()}");
            }
        }

        $this->reparentOrphanedLocations();

        $this->command?->info("E2EPrerequisitesSeeder: seeded {$seeded} module(s).");
    }

    /**
     * Re-parent any ROOT location this seeding pass created under the e2e user's own location.
     *
     * Every module factory resolves a `location_id` through `LocationsModel::factory()`, which mints
     * a fresh location with no parent. A root is neither directly assigned to the e2e user nor a
     * closure descendant of anything they hold, so `applyLocationFiltering()` hides every row that
     * references it — the seeder reports success and the data is invisible.
     *
     * Merely annoying for a module whose own spec creates what it needs; **fatal** for a
     * list+view-only module, which has no create path and can only ever see seeded rows.
     *
     * Re-parenting (rather than assigning the user extra locations, or disabling the scoping in
     * e2e) is deliberate: it reproduces the production arrangement, where every real location
     * descends from the seeded root, so the specs still exercise the scoping they will run under.
     * Closures are rebuilt afterwards because the parent change is applied without events, exactly
     * as LocationsSeeder does for its own bulk insert.
     */
    protected function reparentOrphanedLocations(): void
    {
        $locationsModel = LocationsModel::class;
        $userLocations = UserLocationsModel::class;
        $users = UsersModel::class;

        if (! class_exists($locationsModel) || ! class_exists($userLocations)) {
            return;
        }

        try {
            $anchorId = $userLocations::query()
                ->where('user_id', $users::DEVELOPER)
                ->value('location_id');

            if (! $anchorId) {
                return; // no e2e user location to anchor to — nothing safe to do
            }

            // Everything with no parent EXCEPT the anchor's own root chain. Re-parenting the root a
            // user is assigned to would make it a descendant of itself.
            $rootIds = $locationsModel::query()
                ->whereNull('parent_id')
                ->where('id', '!=', $anchorId)
                ->pluck('id')
                ->all();

            if ($rootIds === []) {
                return;
            }

            $locationsModel::withoutEvents(function () use ($locationsModel, $rootIds, $anchorId) {
                $locationsModel::query()->whereIn('id', $rootIds)->update(['parent_id' => $anchorId]);
            });

            // rebuildClosures() is per-location and walks its own descendants, so rebuilding from
            // every root covers the whole tree. LocationsSeeder does exactly this after its own
            // withoutEvents() insert; there is no model-level "rebuild everything".
            $level = $locationsModel::query()->whereNull('parent_id')->get();
            while ($level->isNotEmpty()) {
                $ids = $level->pluck('id')->all();
                foreach ($level as $location) {
                    $location->rebuildClosures();
                }
                $level = $locationsModel::query()->whereIn('parent_id', $ids)->get();
            }

            $this->command?->line(
                '  re-parented '.count($rootIds).' orphaned root location(s) under the e2e user\'s location'
            );
        } catch (\Throwable $e) {
            $this->command?->warn("  could not re-parent orphaned locations: {$e->getMessage()}");
        }
    }

    protected function classFromPath(string $path): ?string
    {
        $appPath = app_path();
        if (! Str::startsWith($path, $appPath)) {
            return null;
        }

        $relative = Str::of($path)->after($appPath)->trim('/')->replace('/', '\\')->beforeLast('.php');

        return 'App\\'.$relative;
    }

    protected function resolveModelClass(string $factoryClass): ?string
    {
        $factory = new $factoryClass;

        return $factory->modelName() ?: null;
    }
}
