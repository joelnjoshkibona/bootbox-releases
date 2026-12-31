<?php

namespace App\Modules\Kernel\Places\Locations\Services;

use App\Modules\Kernel\Access\Auth\Contracts\DelegatedRights;
use App\Modules\Kernel\Access\Auth\Contracts\PreviewedAccess;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Places\LocationClosures\LocationClosuresModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LocationContextService
{
    /**
     * Get all location IDs accessible by user
     *
     * This combines:
     * 1. Locations directly assigned to the user
     * 2. All descendants of those locations (if includeDescendants = true)
     *
     * @param  bool  $includeDescendants  Whether to include descendant locations
     * @param  int|null  $maxLevel  Maximum level depth (null = all levels)
     * @return array Array of location IDs
     */
    public function getUserAccessibleLocations(
        UsersModel $user,
        bool $includeDescendants = true,
        ?int $maxLevel = null
    ): array {
        // a role preview reaches what the previewed role would, not what the admin does.
        $previewed = app(PreviewedAccess::class)->roleLocationIds($user);
        if ($previewed !== null) {
            return $previewed;
        }

        // the developer reaches every location, assigned there or not.
        if ((string) $user->id === UsersModel::DEVELOPER) {
            return DB::table('locations')->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        // acting as someone reaches their locations too (theirs alone: it does not chain)
        $acting = app(DelegatedRights::class);
        $borrowed = [];
        foreach ($acting->for($user) as $a) {
            $borrowed = array_merge($borrowed, $acting->own(fn () => $this->getUserAccessibleLocations($a['user'], $includeDescendants, $maxLevel)));
        }
        if ($borrowed !== []) {
            return array_values(array_unique(array_merge($acting->own(fn () => $this->getUserAccessibleLocations($user, $includeDescendants, $maxLevel)), $borrowed)));
        }

        // Step 1: Get locations directly assigned to user
        $userLocationIds = UserLocationsModel::where('user_id', $user->id)
            ->pluck('location_id')
            ->toArray();

        if (empty($userLocationIds)) {
            return []; // User has no locations assigned
        }

        // Step 2: If we don't want descendants, just return assigned locations
        if (! $includeDescendants) {
            return $userLocationIds;
        }

        // Step 3: Get all descendants using closure table in a single query
        $query = LocationClosuresModel::query()
            ->whereIn('ancestor_id', $userLocationIds);

        if ($maxLevel !== null) {
            $query->where('depth', '<=', $maxLevel);
        }

        $descendantIds = $query->distinct()->pluck('descendant_id')->toArray();

        // Always include the directly assigned locations (in case closure table
        // is missing self-referencing rows at depth=0)
        return array_values(array_unique(array_merge($userLocationIds, $descendantIds)));
    }

    /**
     * Check if user can access a specific location
     */
    public function canUserAccessLocation(UsersModel $user, int $locationId): bool
    {
        $accessibleLocationIds = $this->getUserAccessibleLocations($user, true);

        return in_array($locationId, $accessibleLocationIds);
    }

    /**
     * Apply location filtering to a query builder
     *
     * @param  int|null  $locationId  Specific location ID to filter (null = consolidated view)
     * @param  bool  $includeDescendants  Whether to include descendants
     * @param  int|null  $maxLevel  Maximum level depth
     */
    public function applyLocationFilter(
        Builder $query,
        UsersModel $user,
        ?int $locationId = null,
        bool $includeDescendants = true,
        ?int $maxLevel = null
    ): Builder {
        $tableName = $query->getModel()->getTable();

        // Check if model has location_id column
        if (! Schema::hasColumn($tableName, 'location_id')) {
            return $query; // Model doesn't support location filtering
        }

        if ($locationId === null || $locationId === 'consolidated') {
            // Consolidated view - show all accessible locations
            $accessibleLocationIds = $this->getUserAccessibleLocations(
                $user,
                $includeDescendants,
                $maxLevel
            );

            if (empty($accessibleLocationIds)) {
                return $query->whereRaw('1 = 0'); // No access - return empty
            }

            return $query->whereIn($tableName.'.location_id', $accessibleLocationIds);
        } else {
            // Specific location filter
            $accessibleLocationIds = $this->getUserAccessibleLocations(
                $user,
                true, // Always check full access for validation
                null
            );

            if (! in_array($locationId, $accessibleLocationIds)) {
                return $query->whereRaw('1 = 0'); // No access - return empty
            }

            if ($includeDescendants) {
                $location = LocationsModel::find($locationId);
                if ($location) {
                    $descendantIds = $location->getDescendantIds($maxLevel);
                    $filterIds = array_merge([$locationId], $descendantIds);
                    // Only show IDs that user has access to
                    $filterIds = array_intersect($filterIds, $accessibleLocationIds);

                    return $query->whereIn($tableName.'.location_id', $filterIds);
                }
            }

            return $query->where($tableName.'.location_id', $locationId);
        }
    }

    /**
     * Get location filter parameters from request
     *
     * @return array ['location_id' => int|null, 'include_descendants' => bool, 'max_level' => int|null]
     */
    public function getLocationFilterFromRequest(Request $request): array
    {
        $locationFilter = $request->get('location_filter', 'consolidated');
        $includeDescendants = $request->boolean('include_descendants', true);
        $maxLevel = $request->get('max_level', null);

        if ($maxLevel !== null) {
            $maxLevel = (int) $maxLevel;
        }

        $locationId = null;
        if ($locationFilter !== 'consolidated' && $locationFilter !== null) {
            $locationId = (int) $locationFilter;
        }

        return [
            'location_id' => $locationId,
            'include_descendants' => $includeDescendants,
            'max_level' => $maxLevel,
        ];
    }

    /**
     * Apply location filtering to a query builder with automatic root/parent handling
     * This is the main entry point for location filtering in list services
     *
     * @param  array  $data  Request data containing location filter parameters
     * @param  bool  $includeNullLocation  When true, records with a NULL location_id are
     *                                     treated as visible to everyone (in addition to the normal accessible-location
     *                                     match) rather than being silently excluded by whereIn()'s NULL-never-matches
     *                                     semantics. Opt-in per caller — defaults to false (current/strict behavior)
     *                                     so this is a no-op for every module that doesn't explicitly ask for it.
     */
    public function applyLocationFiltering(Builder $query, UsersModel $user, array $data, bool $includeNullLocation = false): void
    {
        $tableName = $query->getModel()->getTable();

        // Check if model has location_id column
        if (! Schema::hasColumn($tableName, 'location_id')) {
            return;
        }

        $params = $this->extractLocationFilterParams($data);
        $locationIds = $params['location_ids'];
        $includeDescendants = $params['include_descendants'];
        $maxLevel = $params['max_level'];

        // Apply filter based on location count
        if (empty($locationIds)) {
            // Consolidated view: ALWAYS include descendants (user assigned locations + their children)
            $this->applyConsolidatedFilter($query, $user, true, $maxLevel, $tableName, $includeNullLocation);
        } elseif (count($locationIds) === 1) {
            // Specific location: Only include descendants if user explicitly chooses to
            $this->applySingleLocationFilter($query, $user, $locationIds[0], $includeDescendants, $maxLevel, $tableName, $includeNullLocation);
        } else {
            // Multiple specific locations: Only include descendants if user explicitly chooses to
            $this->applyMultipleLocationFilter($query, $user, $locationIds, $includeDescendants, $maxLevel, $tableName, $includeNullLocation);
        }

        $this->limitToCurrentOrganization($query, $tableName, $includeNullLocation);
    }

    /**
     * a user can be assigned in several organizations, so "the user's locations" spans all of
     * them; a location-bearing row is only ever visible inside the request's organization.
     */
    private function limitToCurrentOrganization(Builder $query, string $table, bool $includeNullLocation): void
    {
        $organizationId = CurrentOrganization::instance()->id();
        if ($organizationId === null) {
            return;
        }

        $query->where(function (Builder $q) use ($table, $organizationId, $includeNullLocation) {
            $q->whereIn("{$table}.location_id", Organizations::locationIdsIn($organizationId));
            if ($includeNullLocation) {
                $q->orWhereNull("{$table}.location_id");
            }
        });
    }

    /**
     * Scope a SINGLE-record fetch (view/edit/delete/deleteCheck, a uuid
     * action, activity history, bulk mode=ids) to the acting user's
     * accessible locations — the record-level counterpart to
     * applyLocationFiltering() above.
     *
     * Location scoping has only ever reached list/export queries. Every
     * generated view/edit/delete/deleteCheck fetches its record by uuid
     * with no scope at all, so a record outside the user's assigned
     * locations is missing from their list but still fully readable,
     * editable and deletable by uuid — this closes that gap generically,
     * for every location-bearing model, in one place.
     *
     * Design (deliberately NOT an Eloquent global scope — see BaseModel::
     * $locationBearing's docblock):
     * 1. Opt-in via the model flag only. A global scope would override
     *    Notifications' deliberate no-op (NotificationsListService keeps
     *    every row visible regardless of location), filter eager-loaded
     *    relations and exists: lookups, and double up on lists that already
     *    apply their own location_filter.
     * 2. Same consolidated set and NULL rule as the sibling list service —
     *    the user's assigned locations plus all descendants (maxLevel
     *    null), ignoring the request's own location_filter (that narrows a
     *    LIST; it must never 404 a single record fetch). $includeNullLocation
     *    defaults to whatever the sibling {Module}ListService's own
     *    $locationScopeIncludesNull says, via listScopeIncludesNull() below.
     * 3. No authenticated user → no scoping (matches
     *    ListServiceTrait::applyLocationFiltering()'s own rule) — this is
     *    a scope, not an auth check; unauthenticated requests are rejected
     *    by the route's own auth:sanctum middleware long before this runs.
     * 4. A model that declares $locationBearing = true but has no
     *    location_id column throws LogicException — a join-based resolver
     *    (e.g. for `users`, reachable only via user_locations) is a
     *    deliberate follow-up, not built here.
     *
     * @throws \LogicException when the model is location-bearing but its
     *                         table has no location_id column.
     */
    public function applyRecordScope(Builder $query, ?UsersModel $user = null, ?bool $includeNullLocation = null): Builder
    {
        $model = $query->getModel();

        if (! ($model instanceof BaseModel) || ! $model::isLocationBearing()) {
            return $query;
        }

        $user ??= Auth::user();
        if (! $user instanceof UsersModel) {
            return $query;
        }

        $table = $model->getTable();
        if (! Schema::hasColumn($table, 'location_id')) {
            throw new \LogicException(get_class($model)." declares \$locationBearing but table {$table} has no location_id column; a join-based location resolver is not supported yet.");
        }

        $includeNullLocation ??= $this->listScopeIncludesNull(get_class($model));

        $this->applyConsolidatedFilter($query, $user, true, null, $table, $includeNullLocation);
        $this->limitToCurrentOrganization($query, $table, $includeNullLocation);

        return $query;
    }

    /**
     * Read the sibling {Module}ListService's own $locationScopeIncludesNull
     * flag, so a single-record fetch treats a NULL location_id exactly like
     * the list it's paired with — the same convention ListServiceTrait
     * relies on elsewhere for a `{Module}{Action}Service` sibling class
     * name, just applied to the List service instead of an action.
     */
    private function listScopeIncludesNull(string $modelClass): bool
    {
        $lastSeparator = strrpos($modelClass, '\\');
        if ($lastSeparator === false) {
            return false;
        }

        $namespace = substr($modelClass, 0, $lastSeparator);
        $shortName = substr($modelClass, $lastSeparator + 1);

        if (! str_ends_with($shortName, 'Model')) {
            return false;
        }

        $listServiceClass = $namespace.'\\Services\\'.substr($shortName, 0, -5).'ListService';

        if (! class_exists($listServiceClass) || ! property_exists($listServiceClass, 'locationScopeIncludesNull')) {
            return false;
        }

        return (bool) (new \ReflectionClass($listServiceClass))->getStaticPropertyValue('locationScopeIncludesNull', false);
    }

    /**
     * Whether the acting user (or $user, when given) may reach $record
     * through applyRecordScope() — true unconditionally for a record that
     * isn't a location-bearing BaseModel at all.
     */
    public function canAccessRecord(Model $record, ?UsersModel $user = null): bool
    {
        if (! ($record instanceof BaseModel) || ! $record::isLocationBearing()) {
            return true;
        }

        return $this->applyRecordScope($record->newQueryWithoutScopes()->whereKey($record->getKey()), $user)->exists();
    }

    /**
     * Guard for a hand-written endpoint that already has the record loaded
     * (rather than building the fetch through applyRecordScope() directly):
     * aborts 404 exactly like a genuinely missing record when out of scope.
     *
     * Caution: a caller inside `catch (\Exception)` turns abort()'s
     * HttpException into a 500, not a 404 — such a caller should build its
     * fetch through applyRecordScope() instead, or call canAccessRecord()
     * and return its own 404 response explicitly.
     */
    public function assertCanAccessRecord(Model $record, ?UsersModel $user = null): void
    {
        if (! $this->canAccessRecord($record, $user)) {
            abort(404, __('Record not found'));
        }
    }

    /**
     * Extract location filter parameters from data and request
     *
     * @param  Request|null  $request
     * @return array ['location_ids' => array, 'include_descendants' => bool, 'max_level' => int|null]
     */
    public function extractLocationFilterParams(array $data, $request = null): array
    {
        $request = $request ?? request();

        $locationFilter = $data['location_filter']
            ?? $request->query('location_filter')
            ?? 'consolidated';

        // Handle array of location IDs
        $locationIds = [];
        if (is_array($locationFilter)) {
            $locationIds = array_map('intval', array_filter($locationFilter));
        } else {
            $locationFilterArray = $request->query('location_filter', []);
            if (is_array($locationFilterArray) && ! empty($locationFilterArray)) {
                $locationIds = array_map('intval', array_filter($locationFilterArray));
            } elseif ($locationFilter !== 'consolidated' && $locationFilter !== null && $locationFilter !== '') {
                $locationIds = [(int) $locationFilter];
            }
        }

        // Normalize to consolidated if empty
        if (empty($locationIds) && ($locationFilter === 'consolidated' || $locationFilter === null || $locationFilter === '')) {
            $locationIds = [];
        }

        $includeDescendants = isset($data['include_descendants'])
            ? (bool) $data['include_descendants']
            : (! $request->has('include_descendants') || (bool) $request->query('include_descendants', true));

        $maxLevel = $data['max_level'] ?? $request->query('max_level') ?? null;
        if ($maxLevel !== null) {
            $maxLevel = (int) $maxLevel;
        }

        return [
            'location_ids' => $locationIds,
            'include_descendants' => $includeDescendants,
            'max_level' => $maxLevel,
        ];
    }

    /**
     * Check if a location is a root location (has no parent)
     *
     * @param  LocationsModel|null  $location
     */
    public function isRootLocation($location): bool
    {
        return $location && $location->parent_id === null;
    }

    /**
     * Check if a location is a parent location (has descendants)
     */
    public function isParentLocation(int $locationId): bool
    {
        return LocationClosuresModel::query()
            ->where('ancestor_id', $locationId)
            ->where('depth', '>', 0)
            ->exists();
    }

    /**
     * Check if a location is root or parent
     *
     * @param  LocationsModel|null  $location
     */
    public function isRootOrParentLocation($location): bool
    {
        if (! $location) {
            return false;
        }

        return $this->isRootLocation($location) || $this->isParentLocation($location->id);
    }

    /**
     * Get root and parent location IDs from a collection of locations
     * Batch processes locations to avoid N+1 queries
     *
     * @return array Array of location IDs that are root or parent
     */
    public function getRootOrParentLocationIds(array $locationIds): array
    {
        if (empty($locationIds)) {
            return [];
        }

        // Batch load all locations
        $locations = LocationsModel::whereIn('id', $locationIds)
            ->get()
            ->keyBy('id');

        // Find root locations (parent_id is null)
        $rootLocationIds = $locations->filter(function ($location) {
            return $this->isRootLocation($location);
        })->keys()->toArray();

        // Batch check for parent locations (has descendants) using a single query
        $parentLocationIds = LocationClosuresModel::query()
            ->whereIn('ancestor_id', $locationIds)
            ->where('depth', '>', 0)
            ->distinct()
            ->pluck('ancestor_id')
            ->toArray();

        return array_unique(array_merge($rootLocationIds, $parentLocationIds));
    }

    /**
     * Apply the resolved location_id constraint to a query, optionally treating
     * a NULL location_id as visible regardless of the accessible-id list.
     */
    private function applyLocationIdConstraint(
        Builder $query,
        string $tableName,
        array $locationIds,
        bool $includeNullLocation
    ): void {
        if ($includeNullLocation) {
            $query->where(function (Builder $q) use ($tableName, $locationIds) {
                $q->whereIn($tableName.'.location_id', $locationIds)
                    ->orWhereNull($tableName.'.location_id');
            });
        } else {
            $query->whereIn($tableName.'.location_id', $locationIds);
        }
    }

    /**
     * Apply consolidated location filter (all accessible locations)
     */
    protected function applyConsolidatedFilter(
        Builder $query,
        UsersModel $user,
        bool $includeDescendants,
        ?int $maxLevel,
        string $tableName,
        bool $includeNullLocation = false
    ): void {
        $accessibleLocationIds = $this->getUserAccessibleLocations(
            $user,
            $includeDescendants,
            $maxLevel
        );

        if (empty($accessibleLocationIds)) {
            if ($includeNullLocation) {
                $query->whereNull($tableName.'.location_id');

                return;
            }
            $query->whereRaw('1 = 0');

            return;
        }

        $this->applyLocationIdConstraint($query, $tableName, $accessibleLocationIds, $includeNullLocation);
    }

    /**
     * Apply single location filter
     * Only includes descendants if user explicitly chooses to (include_descendants = true)
     */
    protected function applySingleLocationFilter(
        Builder $query,
        UsersModel $user,
        int $locationId,
        bool $includeDescendants,
        ?int $maxLevel,
        string $tableName,
        bool $includeNullLocation = false
    ): void {
        // Validate access
        $accessibleLocationIds = $this->getUserAccessibleLocations($user, true, null);
        if (! in_array($locationId, $accessibleLocationIds)) {
            if ($includeNullLocation) {
                $query->whereNull($tableName.'.location_id');

                return;
            }
            $query->whereRaw('1 = 0');

            return;
        }

        // Only include descendants if user explicitly chooses to
        if ($includeDescendants) {
            $location = LocationsModel::find($locationId);
            if ($location) {
                $descendantIds = $location->getDescendantIds($maxLevel);
                $filterIds = array_merge([$locationId], $descendantIds);
                // Only show IDs that user has access to
                $filterIds = array_intersect($filterIds, $accessibleLocationIds);
                $this->applyLocationIdConstraint($query, $tableName, $filterIds, $includeNullLocation);
            } else {
                $this->applyLocationIdConstraint($query, $tableName, [$locationId], $includeNullLocation);
            }
        } else {
            // Specific location only, no descendants
            $this->applyLocationIdConstraint($query, $tableName, [$locationId], $includeNullLocation);
        }
    }

    /**
     * Apply multiple location filter
     * Only includes descendants if user explicitly chooses to (include_descendants = true)
     */
    protected function applyMultipleLocationFilter(
        Builder $query,
        UsersModel $user,
        array $locationIds,
        bool $includeDescendants,
        ?int $maxLevel,
        string $tableName,
        bool $includeNullLocation = false
    ): void {
        // First validate access for all locations
        $accessibleLocationIds = $this->getUserAccessibleLocations($user, true, null);
        $validLocationIds = array_intersect($locationIds, $accessibleLocationIds);

        if (empty($validLocationIds)) {
            if ($includeNullLocation) {
                $query->whereNull($tableName.'.location_id');

                return;
            }
            $query->whereRaw('1 = 0');

            return;
        }

        // Only include descendants if user explicitly chooses to
        if ($includeDescendants) {
            // Batch load all locations to avoid N+1 queries
            $locations = LocationsModel::whereIn('id', $validLocationIds)
                ->get()
                ->keyBy('id');

            $filterLocationIds = [];
            foreach ($validLocationIds as $locationId) {
                $location = $locations->get($locationId);
                if ($location) {
                    $descendantIds = $location->getDescendantIds($maxLevel);
                    $filterLocationIds = array_merge($filterLocationIds, [$locationId], $descendantIds);
                } else {
                    $filterLocationIds[] = $locationId;
                }
            }

            $filterLocationIds = array_unique($filterLocationIds);
            // Only show IDs that user has access to
            $filterLocationIds = array_intersect($filterLocationIds, $accessibleLocationIds);
            $this->applyLocationIdConstraint($query, $tableName, $filterLocationIds, $includeNullLocation);
        } else {
            // Specific locations only, no descendants
            $this->applyLocationIdConstraint($query, $tableName, $validLocationIds, $includeNullLocation);
        }
    }
}
