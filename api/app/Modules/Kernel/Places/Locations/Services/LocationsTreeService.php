<?php

namespace App\Modules\Kernel\Places\Locations\Services;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

/**
 * GET /locations/list?params[tree]=1: every location the caller reaches in the organization,
 * flat with parent ids, so the screen builds the tree. Search and filters do not remove rows; they
 * set `matched`, and the tree table keeps matches with their ancestors.
 */
class LocationsTreeService
{
    private const SORTS = ['name', 'code', 'users_count', 'created_at'];

    public function build(array $data): array
    {
        $visible = LocationsAccess::visibleIds();
        $base = LocationsModel::query()->whereIn('locations.id', $visible ?: [0]);

        $all = (clone $base)->with(['locationType', 'status'])->get();
        $users = $this->usersByLocation($all->pluck('id')->all());

        // Filters the generic list engine does not know: the number of users here.
        $filters = is_array($data['filters'] ?? null) ? $data['filters'] : [];
        $usersFilter = $filters['users'] ?? null;
        unset($filters['users']);
        $matchedQuery = app(LocationsListService::class)->scopedQuery(clone $base, ['filters' => $filters] + $data);
        $matchedIds = array_flip($matchedQuery->pluck('locations.id')->map(fn ($id) => (int) $id)->all());

        $rows = $all->map(function (LocationsModel $l) use ($users) {
            $here = $users[$l->id] ?? [];

            return [
                'id' => $l->id,
                'uuid' => $l->uuid,
                'parent_id' => $l->parent_id,
                'name' => $l->name,
                'code' => $l->code,
                'location_type_id' => $l->location_type_id,
                'type' => $l->locationType?->name,
                'type_code' => $l->locationType?->code,
                'region' => $l->region,
                'status_id' => $l->status_id,
                'status' => (string) $l->status_id === StatusesModel::INACTIVE ? 'inactive' : 'active',
                'is_root' => $l->parent_id === null,
                'users_count' => count($here),
                'users' => array_slice($here, 0, 3),
                'created_at' => $l->created_at?->toIso8601String(),
            ];
        });

        $matched = $rows->filter(fn ($r) => isset($matchedIds[$r['id']]));
        if (is_array($usersFilter) && isset($usersFilter['operator'])) {
            $matched = $matched->filter(fn ($r) => $this->compare($r['users_count'], $usersFilter['operator'], $usersFilter['value'] ?? null));
        }
        $matchedSet = array_flip($matched->pluck('id')->all());

        $sort = in_array($data['params']['sort'] ?? '', self::SORTS, true) ? $data['params']['sort'] : 'name';
        $desc = ($data['params']['order'] ?? 'asc') === 'desc';
        $rows = $rows->map(fn ($r) => $r + ['matched' => isset($matchedSet[$r['id']])])
            ->sortBy(fn ($r) => is_string($r[$sort]) ? mb_strtolower($r[$sort]) : $r[$sort], SORT_REGULAR, $desc)
            ->values();

        return [
            'data' => $rows->all(),
            'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => $rows->count(), 'total' => $rows->count(), 'matched' => $matched->count()],
            'filters' => $filters,
            'params' => $data['params'] ?? [],
            'filterFields' => app(LocationsListService::class)->declaredFilterFields(),
            'counts' => [
                'all' => $all->count(),
                'active' => $all->where('status_id', StatusesModel::ACTIVE)->count(),
                'inactive' => $all->where('status_id', StatusesModel::INACTIVE)->count(),
            ],
            'kpis' => [
                'locations' => $all->count(),
                'active' => $all->where('status_id', StatusesModel::ACTIVE)->count(),
                // the seeded Branch type (LocationTypesSeederData.json)
                'branches' => $all->filter(fn ($l) => $l->locationType?->code === 'BR')->count(),
                'users_assigned' => collect($users)->flatten(1)->pluck('uuid')->unique()->count(),
            ],
        ];
    }

    /**
     * Users assigned directly at each location: [location_id => [{uuid, name, initials}]], first names first.
     *
     * @param  int[]  $locationIds
     * @return array<int, array<int, array{uuid: string, name: string, initials: string}>>
     */
    public function usersByLocation(array $locationIds): array
    {
        $rows = UserLocationsModel::query()->whereIn('location_id', $locationIds ?: [0])->whereNotIn('user_id', [UsersModel::DEVELOPER, UsersModel::SYSTEM])->with('user:id,uuid,name')->orderBy('created_at')->get();
        $out = [];
        foreach ($rows as $ul) {
            if (! $ul->user) {
                continue;
            }
            $out[(int) $ul->location_id][] = ['uuid' => $ul->user->uuid, 'name' => $ul->user->name, 'initials' => $this->initials($ul->user->name)];
        }

        return $out;
    }

    public function initials(string $name): string
    {
        return mb_strtoupper(mb_substr(collect(preg_split('/\s+/', trim($name)))->map(fn ($w) => mb_substr($w, 0, 1))->implode(''), 0, 2));
    }

    private function compare(int $actual, string $operator, mixed $value): bool
    {
        $v = is_array($value) ? ($value[0] ?? null) : $value;
        $v = is_numeric($v) ? (int) $v : null;

        return match ($operator) {
            'eq' => $v !== null && $actual === $v,
            'neq' => $v !== null && $actual !== $v,
            'gt' => $v !== null && $actual > $v,
            'gte' => $v !== null && $actual >= $v,
            'lt' => $v !== null && $actual < $v,
            'lte' => $v !== null && $actual <= $v,
            'between' => is_array($value) && count($value) === 2 && $actual >= (int) $value[0] && $actual <= (int) $value[1],
            default => true,
        };
    }
}
