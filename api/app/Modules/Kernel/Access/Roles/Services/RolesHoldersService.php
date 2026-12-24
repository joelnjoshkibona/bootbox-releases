<?php

namespace App\Modules\Kernel\Access\Roles\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\ModelNotFoundException;

/**
 * GET /roles/{uuid}/holders: the users who hold a role in the current organization. A main role is held
 * as a user's main role (no locations); a custom role is held at locations, listed with each user.
 *
 * With `filters` or `params` it answers the list contract for the role's Users tab: filters `search`
 * (contains: name, email, phone and the locations) and `direct` (yes | no, `in` / `eq` or `nin` / `neq`); params page,
 * per_page (up to 100), sort (name) and order. `counts.all` ignores the filters. Without them it keeps the plain array.
 */
class RolesHoldersService
{
    public function execute(array $params): array
    {
        try {
            $role = RolesModel::where('uuid', $params['uuid'] ?? '')->firstOrFail();
        } catch (ModelNotFoundException) {
            return Helpers::error(__('messages.not_found', ['resource' => 'Role']), 404);
        }

        $insights = RolesInsights::make();
        $userIds = $insights->holderIds($role);
        $users = UsersModel::query()->whereIn('id', $userIds)->orderBy('name')->get();

        $primary = UserLocationsModel::query()->where('is_primary', true)->whereIn('user_id', $userIds)->with('role:id,name')->get()->keyBy('user_id');
        $locationIds = $role->isMain() ? [] : collect($userIds)->flatMap(fn ($id) => $insights->locationIds($role, $id))->unique()->all();
        $locations = LocationsModel::query()->whereIn('id', $locationIds)->get(['id', 'uuid', 'name'])->keyBy('id');

        $users = $users->map(function (UsersModel $user) use ($role, $insights, $primary, $locations) {
            $row = $primary->get($user->id);

            return [
                'uuid' => $user->uuid,
                'name' => $user->name,
                'initials' => $this->initials((string) $user->name),
                'email' => $user->email,
                'phone' => $user->phone,
                'main_role' => $row?->role?->name,
                'locations' => $role->isMain() ? [] : collect($insights->locationIds($role, $user->id))
                    ->map(fn ($id) => $locations->get($id))->filter()->map(fn ($l) => ['uuid' => $l->uuid, 'name' => $l->name])->values()->all(),
                'direct' => array_values((array) ($row?->granted_permissions ?? [])),
                'direct_count' => count((array) ($row?->granted_permissions ?? [])),
            ];
        })->values()->all();

        if (isset($params['filters']) || isset($params['params'])) {
            return $this->page($users, $params);
        }

        return Helpers::success($users, __('messages.retrieved', ['resource' => 'Role holders']));
    }

    /** @param  array<int, array<string, mixed>>  $users */
    private function page(array $users, array $query): array
    {
        $valid = validator($query, [
            'filters' => ['nullable', 'array'],
            'params' => ['nullable', 'array'],
            'params.page' => ['nullable', 'integer', 'min:1'],
            'params.per_page' => ['nullable', 'integer', 'min:1'],
            'params.sort' => ['nullable', 'string', 'in:name'],
            'params.order' => ['nullable', 'string', 'in:asc,desc'],
        ])->validate();
        $filters = $valid['filters'] ?? [];
        $params = $valid['params'] ?? [];

        $all = collect($users);
        $needle = mb_strtolower(trim((string) ($filters['search']['value'] ?? '')));
        $rows = $all->filter(function (array $row) use ($filters, $needle) {
            if (isset($filters['direct']) && ! $this->filterAccepts($filters['direct'], $row['direct_count'] > 0 ? 'yes' : 'no')) {
                return false;
            }

            return $needle === '' || str_contains(mb_strtolower($row['name'].' '.$row['email'].' '.$row['phone'].' '.implode(' ', array_column($row['locations'], 'name'))), $needle);
        });
        $rows = $rows->sortBy(fn (array $row) => mb_strtolower((string) $row['name']), SORT_REGULAR, ($params['order'] ?? 'asc') === 'desc')->values();

        $perPage = min(100, max(1, (int) ($params['per_page'] ?? 25)));
        $total = $rows->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $current = min(max(1, (int) ($params['page'] ?? 1)), $lastPage);
        $slice = $rows->slice(($current - 1) * $perPage, $perPage)->values();

        return Helpers::success([
            'data' => $slice->all(),
            'meta' => ['current_page' => $current, 'from' => $total ? ($current - 1) * $perPage + 1 : null, 'last_page' => $lastPage, 'per_page' => $perPage, 'to' => $total ? ($current - 1) * $perPage + $slice->count() : null, 'total' => $total],
            'counts' => ['all' => $all->count()],
            'filterFields' => [
                ['key' => 'search', 'label' => 'Search', 'type' => 'text'],
                ['key' => 'direct', 'label' => 'Direct grants', 'type' => 'select', 'options' => [['id' => 'yes', 'name' => 'Has direct grants'], ['id' => 'no', 'name' => 'No direct grants']]],
            ],
        ], __('messages.retrieved', ['resource' => 'Role holders']));
    }

    /** One filter: `in` / `eq` keep the listed values, `nin` / `neq` drop them. */
    private function filterAccepts(array $filter, string $value): bool
    {
        $listed = in_array($value, array_map('strval', (array) ($filter['value'] ?? [])), true);

        return in_array($filter['operator'] ?? 'in', ['nin', 'neq'], true) ? ! $listed : $listed;
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name)) ?: [];

        return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1).(count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
    }
}
