<?php

namespace App\Modules\Kernel\Organizations\Organizations;

use App\Modules\Kernel\Access\Auth\Contracts\DelegatedRights;
use App\Modules\Kernel\Organizations\Organizations\Scopes\OrganizationScope;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Database\Eloquent\Builder;

/**
 * organizations are root locations (parent_id NULL); a user's place in it and their main role live on
 * user_locations. Lookups here ignore OrganizationScope, since they decide which organization
 * the request may enter in the first place.
 */
class Organizations
{
    /** Slugs that are routes of the SPA or the API, so no organization may take them. */
    public const RESERVED_SLUGS = ['login', 'orgs', 'design', 'api', 'f', 'admin', 'accept-invitation', 'app'];

    /**
     * The platform's reserved slugs and the ones modules add for pages of their own outside an organization
     * ("reserved_slugs": ["portal"] in module.json). A switched-off module's stay reserved: it may be switched on again.
     *
     * @return string[]
     */
    public static function reservedSlugs(): array
    {
        $declared = array_map(fn (array $module) => (array) ($module['manifest']['reserved_slugs'] ?? []), array_values(ModuleRegistry::all()));

        return array_values(array_unique(array_merge(self::RESERVED_SLUGS, ...$declared)));
    }

    public static function slugAvailable(string $slug): bool
    {
        return ! in_array($slug, self::reservedSlugs(), true)
            && ! LocationsModel::withoutGlobalScope(OrganizationScope::class)->withTrashed()->where('slug', $slug)->exists();
    }

    /** Every organization: the root locations. */
    public static function query(): Builder
    {
        return LocationsModel::withoutGlobalScope(OrganizationScope::class)->whereNull('parent_id');
    }

    public static function find(int $id): ?LocationsModel
    {
        return static::query()->whereKey($id)->first();
    }

    public static function findBySlug(string $slug): ?LocationsModel
    {
        return static::query()->where('slug', $slug)->first();
    }

    /** Subquery: ids of every location in the same organization as $locationId (one primary per user per organization). */
    public static function locationIdsInOrganizationOf(int $locationId): Builder
    {
        $locations = LocationsModel::withoutGlobalScope(OrganizationScope::class);

        return $locations->clone()->select('id')
            ->where('organization_id', $locations->clone()->select('organization_id')->whereKey($locationId));
    }

    /** Subquery: ids of every location inside one organization's tree. */
    public static function locationIdsIn(int $organizationId): Builder
    {
        return LocationsModel::withoutGlobalScope(OrganizationScope::class)
            ->select('id')->where('organization_id', $organizationId);
    }

    /** The user's assignments inside one organization's tree. */
    public static function assignments(UsersModel $user, int $organizationId): Builder
    {
        return UserLocationsModel::query()
            ->where('user_id', $user->id)
            ->whereIn('location_id', LocationsModel::withoutGlobalScope(OrganizationScope::class)
                ->select('id')->where('organization_id', $organizationId));
    }

    /** A user is in an organization when assigned anywhere in the organization's tree. The developer account reaches every organization. */
    public static function hasUser(UsersModel $user, int $organizationId): bool
    {
        if ((string) $user->id === UsersModel::DEVELOPER) {
            return true;
        }

        // acting as someone of that organization lets them in while it holds
        return static::assignments($user, $organizationId)->exists()
            || app(DelegatedRights::class)->for($user, $organizationId) !== [];
    }

    /** The organization ids the user belongs to. */
    public static function idsFor(UsersModel $user): array
    {
        return LocationsModel::withoutGlobalScope(OrganizationScope::class)
            ->whereIn('id', UserLocationsModel::query()->select('location_id')->where('user_id', $user->id))
            ->distinct()->pluck('organization_id')->filter()->values()->all();
    }

    /** The organization of the user's primary assignment, else their first one. */
    public static function defaultFor(UsersModel $user): ?LocationsModel
    {
        $locationId = UserLocationsModel::query()->where('user_id', $user->id)
            ->orderByDesc('is_primary')->orderBy('created_at')->value('location_id');

        $organizationId = $locationId
            ? LocationsModel::withoutGlobalScope(OrganizationScope::class)->whereKey($locationId)->value('organization_id')
            : null;

        return $organizationId ? static::find($organizationId) : null;
    }

    /** The user's main role in the organization: role_id on their primary row there. */
    public static function mainRoleId(UsersModel $user, int $organizationId): ?int
    {
        return static::assignments($user, $organizationId)
            ->orderByDesc('is_primary')->orderBy('created_at')->value('role_id');
    }
}
