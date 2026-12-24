<?php

namespace App\Platform\Support\Search;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Places\Locations\Services\LocationContextService;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Extra narrowing a searchable module needs on top of the select search, for models that are not
 * organization-scoped tables themselves (named by `scope` in registry_search.json).
 */
class SearchScopes
{
    /** Users are shared across organizations: only users assigned in this organization, inside the viewer's locations. */
    public static function users(Builder $query): Builder
    {
        $organizationId = CurrentOrganization::instance()->id();
        $viewer = Auth::user();
        if (! $organizationId || ! $viewer instanceof UsersModel) {
            return $query->whereRaw('1 = 0');
        }

        $locationIds = array_values(array_intersect(
            app(LocationContextService::class)->getUserAccessibleLocations($viewer, true),
            Organizations::locationIdsIn($organizationId)->pluck('id')->all()
        ));

        return $query
            ->whereNotIn('users.id', [UsersModel::DEVELOPER, UsersModel::SYSTEM])
            ->whereIn('users.id', UserLocationsModel::query()->select('user_id')->whereIn('location_id', $locationIds));
    }

    /** The developer role belongs to the platform, not to an organization. */
    public static function roles(Builder $query): Builder
    {
        return $query->where('roles.id', '!=', RolesModel::DEVELOPER);
    }
}
