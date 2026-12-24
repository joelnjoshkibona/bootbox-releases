<?php

namespace App\Modules\Kernel\Access\Auth\Services\Profile;

use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\Locations\Services\LocationContextService;
use Illuminate\Support\Facades\Auth;

/**
 * Every location the signed-in user can work in: the ones they are assigned
 * to plus everything beneath them in the tree — exactly the locations where
 * the permission gate's ancestor walk finds an assignment for an X-Location-Id
 * (anywhere else every check is a 403). Feeds the sidebar location switcher.
 *
 * Not to be confused with GET /users/{uuid}/locations, which lists only the
 * direct user_locations rows (what an admin manages on the user's page).
 *
 * Rows come back in tree order (parents before their children, siblings by
 * name) with a `depth` relative to the topmost accessible location, so the
 * switcher can indent without rebuilding the tree itself.
 */
class AccessibleLocationsService
{
    public function execute(): array
    {
        $ids = app(LocationContextService::class)->getUserAccessibleLocations(Auth::user(), true);
        if (empty($ids)) {
            return [];
        }

        $locations = LocationsModel::query()
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->get(['id', 'uuid', 'name', 'parent_id', 'location_type_id']);

        $byParent = $locations->groupBy(
            fn ($location) => $locations->contains('id', $location->parent_id) ? $location->parent_id : 'root'
        );

        $ordered = [];
        $walk = function ($parentKey, int $depth) use (&$walk, &$ordered, $byParent) {
            foreach ($byParent->get($parentKey, []) as $location) {
                $ordered[] = [
                    'id' => $location->id,
                    'uuid' => $location->uuid,
                    'name' => $location->name,
                    'parent_id' => $location->parent_id,
                    'location_type_id' => $location->location_type_id,
                    'depth' => $depth,
                ];
                $walk($location->id, $depth + 1);
            }
        };
        $walk('root', 0);

        return $ordered;
    }
}
