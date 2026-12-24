<?php

namespace App\Modules\Kernel\Places\Locations\Seeders;

use App\Modules\Kernel\Organizations\Organizations\Scopes\OrganizationScope;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class LocationsSeeder extends Seeder
{
    private $jsonData = [];

    public function run(): void
    {
        $jsonPath = __DIR__.'/LocationsSeederData.json';
        if (File::exists($jsonPath)) {
            $this->jsonData = json_decode(File::get($jsonPath), true);
        }

        $this->permissions();
        $this->seedData();
    }

    protected function permissions(): void
    {
        Helpers::saveModuleCRUDPermissions('Locations');
        if (isset($this->jsonData['permissions'])) {
            foreach ($this->jsonData['permissions'] as $record) {
                Helpers::savePermission($record);
            }
        }
    }

    protected function seedData(): void
    {
        if (isset($this->jsonData['data'])) {
            LocationsModel::withoutEvents(function () {
                foreach ($this->jsonData['data'] as $record) {
                    if (LocationsModel::query()->where('id', $record['id'])->exists()) {
                        continue;
                    }
                    LocationsModel::create($record);
                }
            });

            $this->rebuildAllClosures();
        }
    }

    /**
     * Bug (found live, 2026-08-23): withoutEvents() above deliberately
     * suppresses LocationsModel::created() -- and with it,
     * rebuildClosures() -- to avoid firing every OTHER created-event
     * listener during bulk seeding. That also left location_closures with
     * zero rows for every seeded location, including the root
     * "ORGANIZATION" itself. Every location ever created under it since
     * (via the real Create form, not just seeding) still correctly got its
     * OWN self-closure row (LocationsCreateService goes through the normal
     * Eloquent create() path, which fires the event) -- but its
     * parent-linking step reads the PARENT's existing closures
     * (LocationClosuresModel::where('descendant_id', $parentId)) to build
     * on, and a parent with none produces nothing to link against. The
     * child ends up isolated (linked only to itself), permanently invisible
     * to any include_descendants=1-scoped query rooted above it -- for the
     * location's entire lifetime, not just once. Confirmed via a real
     * generated CRUD spec: a child created under the seeded root vanished
     * from the module's own list page immediately after creation.
     *
     * Fixed by rebuilding closures for the freshly-seeded tree here,
     * strictly parent-before-child. rebuildClosures() itself is NOT
     * root-down safe to call on a tree that's still fully broken --
     * getDescendantIds() reads descendants FROM the closure table, so a
     * root's own call finds no descendants to process yet when the table
     * starts empty. Walking level-by-level via the raw parent_id column
     * (never the closure table) guarantees each node's parent already has
     * correct closures by the time that node's own rebuildClosures() runs.
     */
    public function rebuildAllClosures(): void
    {
        // Maintenance across every organization, so ignore the organization scope.
        $locations = fn () => LocationsModel::withoutGlobalScope(OrganizationScope::class);
        $level = $locations()->whereNull('parent_id')->get();

        while ($level->isNotEmpty()) {
            $ids = $level->pluck('id')->all();
            foreach ($level as $location) {
                $location->rebuildClosures();
            }
            $level = $locations()->whereIn('parent_id', $ids)->get();
        }
    }
}
