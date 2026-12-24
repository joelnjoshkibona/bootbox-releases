<?php

namespace App\Modules\Kernel\Places\Locations\Middlewares;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\Locations\Services\LocationsAccess;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A user reaches their own locations and every location below them, never a sibling or a parent. Every route that
 * names a location (/locations/{uuid}/…) or an assignment (/user-locations/{uuid}) answers 403 outside that reach,
 * so view, edit, delete, users and assignments all follow the same rule as the lists.
 */
class WithinReach
{
    public function handle(Request $request, Closure $next): Response
    {
        $uuid = $request->route('uuid');
        if ($uuid !== null) {
            $locationId = str_starts_with($request->path(), 'api/user-locations/')
                ? UserLocationsModel::withoutGlobalScopes()->where('uuid', $uuid)->value('location_id')
                : LocationsModel::withoutGlobalScopes()->where('uuid', $uuid)->value('id');
            // Another organization's location is not this one's business: the route answers 404 for it as before.
            $organizationId = CurrentOrganization::instance()->id();
            $inThisOrganization = $locationId !== null && $organizationId !== null
                && Organizations::locationIdsIn($organizationId)->whereKey($locationId)->exists();
            if ($inThisOrganization) {
                LocationsAccess::assertReach((int) $locationId);
            }
        }

        return $next($request);
    }
}
