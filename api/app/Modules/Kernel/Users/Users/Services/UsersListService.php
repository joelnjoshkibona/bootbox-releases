<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersFlags;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UsersListService
{
    use ListServiceTrait;

    /**
     * Bulk actions available on this list. Each key must correspond to a
     * service class whose suffix is the PascalCase of the key, e.g.
     * 'activate' -> UsersActivateService. Resolved dynamically by
     * app(ListServiceTrait::class)->processBulkAction() — see UsersActivateService /
     * UsersDeactivateService for the actual implementations.
     */
    protected static array $bulkActions = ['activate', 'deactivate', 'reinvite'];

    /** an action that needs more than Users.bulkAction (the same permission as its single-row endpoint). */
    protected static array $bulkActionPermissions = ['reinvite' => 'Users.resendInvitation'];

    protected static array $defaultListFilters = [];

    /**
     * List of columns that can be filtered
     */
    protected static array $filterableFields = ['userLocations.location_id', 'name', 'username', 'email', 'phone', 'password', 'password_set_at', 'status_id', 'last_logged_in_at', 'id', 'uuid', 'created_at'];

    /**
     * List of columns that can be sorted
     */
    protected static array $sortableFields = ['created_at', 'name', 'username', 'email', 'phone', 'password', 'password_set_at', 'status_id', 'last_logged_in_at', 'id'];

    /**
     * List of relationships and their fields that can be filtered
     * Format: ['relationship' => ['field1', 'field2']]
     */
    protected static array $filterableRelationships = [];

    /**
     * List of relationships to eager load
     */
    protected static array $eagerLoadRelationships = ['status', 'creator', 'updater'];

    /**
     * Columns the `search` filter matches; a dotted entry searches a relation's column.
     */
    protected static array $searchableFields = ['name', 'username', 'email', 'phone'];

    /** @return string[] the roles a user may be given, and one the product leaves out while someone here still holds it */
    private function rolesToFilter(): array
    {
        $held = array_filter(MainRoles::choices()['hide'], fn (string $key) => UsersInOrganization::countHolding($key) > 0);

        return array_merge(MainRoles::offered(), $held);
    }

    /**
     * The filter fields the list UI offers: `search` first, short fixed sets as
     * `select`, anything that grows as `select_paginated` over its module's /select endpoint.
     *
     * @return array<int, array<string, mixed>>
     */
    public function filterFields(): array
    {
        return [
            ['key' => 'search', 'label' => 'Search', 'type' => 'text'],
            ['key' => 'main_role', 'label' => 'Main role', 'type' => 'select', 'options' => collect(MainRoles::roles())->only($this->rolesToFilter())->map(fn ($r, $key) => ['value' => $key, 'label' => $r[0]])->values()],
            ['key' => 'status_id', 'label' => 'Status', 'type' => 'select', 'options' => StatusesModel::query()->select(['id', 'name'])->get()],
            ['key' => 'primary_location', 'label' => 'Primary location', 'type' => 'select_paginated', 'module' => 'Locations', 'below' => true],
            ['key' => 'two_factor', 'label' => 'Two-step verification', 'type' => 'select', 'options' => [['value' => 'on', 'label' => 'On'], ['value' => 'pending', 'label' => 'Pending'], ['value' => 'off', 'label' => 'Off']]],
            ['key' => 'last_logged_in_at', 'label' => 'Last active', 'type' => 'date'],
        ];
    }

    /**
     * Get a paginated list of items
     *
     * @param  array  $data  Request data
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a delegation
     *                               service forcing a parent-record filter). Defaults to a fresh, unscoped
     *                               query when omitted — every existing caller keeps its current behavior.
     * @return array Paginated results
     */
    public function execute(array $data, bool $export = false, string $format = 'csv', ?Builder $query = null): mixed
    {
        // Initialize params array if not provided
        $data['params'] = $data['params'] ?? [];
        $data['filters'] = $data['filters'] ?? [];

        $validData = $this->validateData($data);

        if ($export) {
            return $this->export($validData, $format, $query);
        } else {
            return $this->process($validData, $query);
        }
    }

    /**
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a delegation
     *                               service forcing a parent-record filter). Defaults to a fresh, unscoped
     *                               query when omitted — every existing caller keeps its current behavior.
     */
    public function execute_bulkAction(array $data, ?Builder $query = null): array
    {
        return $this->processBulkAction($data, UsersModel::applyRecordScope($query ?? UsersModel::query()));
    }

    /** Batch mode's All that match: the organization filters (main role, primary location, two-step) as the list applies them. */
    protected function applyBulkFilters(Builder $query, array $filters, array $extra = []): void
    {
        $this->applyListScope($query, ['filters' => $this->applyOrganizationFilters($query, $filters)] + $extra);
    }

    public function export(array $data, string $format = 'csv', ?Builder $query = null): mixed
    {
        return $this->exportData($data, UsersModel::applyRecordScope($query ?? UsersModel::query()), false, $format);
    }

    protected function formatDataForExport(array $data): array
    {
        return $data;
    }

    /**
     * Validate input data
     *
     * @param  array  $data  Request data
     * @return array Validated data
     */
    protected function validateData(array $data): array
    {
        return validator(
            $data,
            [
                'filters' => ['nullable', 'array'],
                'params' => ['nullable', 'array'],
                'params.page' => ['nullable', 'integer'],
                'params.per_page' => ['nullable', 'integer'],
                'params.sort' => ['nullable', 'string'],
                'params.order' => ['nullable', 'string'],
                'params.paginate' => ['nullable'],
            ]
        )->validate();
    }

    /**
     * Process the list request
     *
     * @param  array  $data  Validated request data
     * @param  Builder|null  $query  Base query, pre-scoped by a caller. Defaults to a
     *                               fresh, unscoped query when omitted.
     */
    protected function process(array $data, ?Builder $query = null): array
    {
        $processListQuery = UsersModel::applyRecordScope($query ?? UsersModel::query()); // only the records the caller may see

        // Filters and sorts that live on the user's rows in this organization (main role, primary location, two-step).
        $data['filters'] = $this->applyOrganizationFilters($processListQuery, $data['filters'] ?? []);
        if (($data['params']['sort'] ?? null) === 'main_role') {
            $this->orderByMainRole($processListQuery, ($data['params']['order'] ?? 'asc') === 'desc' ? 'desc' : 'asc');
            $data['params']['sort'] = 'name';
        }

        $data = $this->processListQuery($data, $processListQuery, true, fn (array $rows) => $this->enrich($rows));

        return Helpers::success($data, 'Records fetched successfully');
    }

    /** One user as a list row (the shape GET /users/list returns), e.g. for the invite and main-role responses. */
    public function rowFor(int $userId): array
    {
        $user = UsersModel::query()->with(['status'])->findOrFail($userId);

        return $this->enrich([$user->toArray()])[0];
    }

    /** The user's primary row inside the current organization (one per organization). */
    private function primaryRows(): Builder
    {
        return UserLocationsModel::withoutGlobalScopes()->whereNull('deleted_at')->where('is_primary', true)
            ->whereIn('location_id', Organizations::locationIdsIn((int) CurrentOrganization::instance()->id()));
    }

    /**
     * Applies main_role / primary_location / two_factor and returns the rest for the generic filters.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function applyOrganizationFilters(Builder $query, array $filters): array
    {
        $values = fn ($f) => array_values(array_filter((array) (is_array($f) && array_key_exists('value', $f) ? $f['value'] : $f), fn ($v) => $v !== '' && $v !== null));

        if (isset($filters['main_role'])) {
            $roleIds = array_filter(array_map(fn ($key) => MainRoles::idFor((string) $key), $values($filters['main_role'])));
            $query->whereIn('users.id', $this->primaryRows()->select('user_id')->whereIn('role_id', $roleIds ?: [0]));
        }
        if (isset($filters['primary_location'])) {
            $ids = $values($filters['primary_location']);
            if (! empty($filters['primary_location']['below'])) {
                $ids = DB::table('location_closures')->whereIn('ancestor_id', $ids)->pluck('descendant_id')->merge($ids)->unique()->all();
            }
            $query->whereIn('users.id', $this->primaryRows()->select('user_id')->whereIn('location_id', $ids ?: [0]));
        }
        if (isset($filters['two_factor'])) {
            $states = $values($filters['two_factor']);
            $query->where(function (Builder $q) use ($states) {
                foreach ($states as $state) {
                    match ($state) {
                        'on' => $q->orWhereNotNull('users.two_factor_confirmed_at'),
                        // pending: invited and not joined yet; a user who waits for a new password has joined
                        'pending' => $q->orWhere(fn (Builder $p) => $p->whereNull('users.two_factor_confirmed_at')->where('users.status_id', StatusesModel::PENDING)->whereNotExists(UsersResetLink::openLink())),
                        default => $q->orWhere(fn (Builder $p) => $p->whereNull('users.two_factor_confirmed_at')->where(fn (Builder $w) => $w->where('users.status_id', '!=', StatusesModel::PENDING)->orWhereExists(UsersResetLink::openLink()))),
                    };
                }
            });
        }
        unset($filters['main_role'], $filters['primary_location'], $filters['two_factor']);

        return $filters;
    }

    private function orderByMainRole(Builder $query, string $direction): void
    {
        $rank = collect(array_keys(MainRoles::roles()))->map(fn ($key) => 'WHEN '.(int) MainRoles::idFor($key).' THEN '.UsersInOrganization::rank($key))->implode(' ');
        $query->orderByRaw('(SELECT CASE ul.role_id '.$rank.' ELSE 9 END FROM user_locations ul WHERE ul.user_id = users.id AND ul.is_primary = 1 AND ul.deleted_at IS NULL AND ul.location_id IN (SELECT id FROM locations WHERE organization_id = ?) LIMIT 1) '.$direction, [(int) CurrentOrganization::instance()->id()]);
    }

    /**
     * Adds main_role, primary_location, two_factor, reset_link (whether you may send the user a link to set a new password,
     * and if not why), reset_link_sent_at and _expires_at (while they wait for a new password), sign_in_ids, last_active_at,
     * direct_count and flag to the page's rows.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function enrich(array $rows): array
    {
        $ids = array_column($rows, 'id');
        $primary = $this->primaryRows()->whereIn('user_id', $ids)->get()->keyBy('user_id');
        $roles = RolesModel::withoutGlobalScopes()->whereIn('id', $primary->pluck('role_id')->unique())->pluck('name', 'id');
        $locations = LocationsModel::withoutGlobalScopes()->whereIn('id', $primary->pluck('location_id')->unique())->get(['id', 'uuid', 'name'])->keyBy('id');
        $flags = UsersFlags::for(array_map('intval', $ids)); // the flags other modules add to each row
        $resetLink = app(UsersResetLink::class);
        $links = $resetLink->open(array_map('intval', $ids));
        $me = Auth::id() !== null ? UsersInOrganization::mainRoleKey((int) Auth::id()) : null;

        return array_map(function (array $row) use ($primary, $roles, $locations, $flags, $resetLink, $links, $me) {
            $ul = $primary->get($row['id']);
            $name = $ul ? ($roles[$ul->role_id] ?? null) : null;
            $loc = $ul ? $locations->get($ul->location_id) : null;
            $confirmed = ! empty($row['two_factor_confirmed_at']);
            $pending = ($row['status_id'] ?? null) == StatusesModel::PENDING;
            // waiting for a new password: pending, with a link sent and not used yet
            $link = $pending ? $links->get((int) $row['id']) : null;
            $why = $resetLink->why([
                'id' => (int) $row['id'], 'name' => (string) ($row['name'] ?? ''), 'email' => $row['email'] ?? null, 'status_id' => $row['status_id'] ?? null,
                'in_organization' => $ul !== null, 'main_role' => $name ? RolesModel::keyFor($name) : null, 'main_role_label' => $name, 'waiting' => $link !== null,
            ], $me);

            return $row + [
                'main_role' => $name ? ['key' => RolesModel::keyFor($name), 'label' => $name] : null,
                'primary_location' => $loc ? ['uuid' => $loc->uuid, 'name' => $loc->name] : null,
                'two_factor' => $confirmed ? 'on' : ($pending && $link === null ? 'pending' : 'off'),
                'reset_link' => ['can' => $why === null, 'reason' => $why],
                'reset_link_sent_at' => $link?->created_at?->toIso8601String(),
                'reset_link_expires_at' => $link?->expires_at?->toIso8601String(),
                'sign_in_ids' => ['username' => $row['username'] ?? null, 'phone' => $row['phone'] ?? null, 'email' => $row['email'] ?? null],
                'last_active_at' => $row['last_logged_in_at'] ?? null,
                'direct_count' => $ul ? count($ul->granted_permissions ?? []) : 0,
                'flag' => $flags[(int) $row['id']] ?? null,
            ];
        }, $rows);
    }
}
