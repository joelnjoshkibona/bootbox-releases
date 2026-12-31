<?php

namespace App\Modules\Kernel\Places\Locations\Services;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Auth;

/**
 * Which locations the caller reaches in the current organization: their assignments and
 * everything below them, inside the request's organization. Owners and admins are assigned at
 * the root, so they reach everything.
 */
class LocationsAccess
{
    /** @return int[] */
    public static function visibleIds(): array
    {
        $organizationId = CurrentOrganization::instance()->id();
        $user = Auth::user();
        if (! $organizationId || ! $user instanceof UsersModel) {
            return [];
        }

        return array_values(array_map('intval', array_intersect(
            app(LocationContextService::class)->getUserAccessibleLocations($user, true),
            Organizations::locationIdsIn($organizationId)->pluck('id')->all()
        )));
    }

    public static function canReach(int $locationId): bool
    {
        return in_array($locationId, self::visibleIds(), true);
    }

    /** 403 when the location is outside the caller's reach (the page shows "not one of their locations"). */
    public static function assertReach(int $locationId): void
    {
        if (! self::canReach($locationId)) {
            abort(403, __('This location is outside your assigned locations.'));
        }
    }
}
