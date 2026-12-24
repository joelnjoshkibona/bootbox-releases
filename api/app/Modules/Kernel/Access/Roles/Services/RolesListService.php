<?php

namespace App\Modules\Kernel\Access\Roles\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

class RolesListService
{
    use ListServiceTrait;

    protected static array $bulkActions = [];

    protected static array $defaultListFilters = [];

    /**
     * List of columns that can be filtered
     */
    protected static array $filterableFields = ['name', 'role_type', 'status_id', 'id', 'uuid', 'created_at'];

    /**
     * List of columns that can be sorted
     */
    protected static array $sortableFields = ['created_at', 'name', 'role_type', 'status_id', 'id'];

    /** Sorts the list UI offers besides the columns: the seeded order, and the two counts. */
    private const SPECIAL_SORTS = ['default', 'permissions', 'users'];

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
    protected static array $searchableFields = ['name', 'description'];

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
            ['key' => 'type', 'label' => 'Type', 'type' => 'select', 'options' => [['value' => 'main', 'label' => 'Main role'], ['value' => 'custom', 'label' => 'Custom (location) role']]],
            ['key' => 'users', 'label' => 'Users', 'type' => 'number'],
            ['key' => 'permissions', 'label' => 'Permissions', 'type' => 'number'],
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
        return $this->processBulkAction($data, $query ?? RolesModel::query());
    }

    public function export(array $data, string $format = 'csv', ?Builder $query = null): mixed
    {
        return $this->exportData($data, $query ?? RolesModel::query(), false, $format);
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
        $query ??= RolesInsights::visible();
        $insights = RolesInsights::make();

        // Filters that are not columns: type (main | custom), users and permissions (counts).
        $filters = $data['filters'] ?? [];
        $type = Arr::pull($filters, 'type');
        $users = Arr::pull($filters, 'users');
        $permissions = Arr::pull($filters, 'permissions');
        $data['filters'] = $filters;

        if ($type !== null) {
            $values = array_map(fn ($v) => $v === 'main' ? 'system' : 'custom', array_values(array_filter((array) ($type['value'] ?? []), fn ($v) => in_array($v, ['main', 'custom'], true))));
            $negate = in_array($type['operator'] ?? 'in', ['nin', 'neq'], true);
            if ($values) {
                $negate ? $query->whereNotIn('role_type', $values) : $query->whereIn('role_type', $values);
            }
        }

        $sort = $data['params']['sort'] ?? 'default';
        $order = ($data['params']['order'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
        $counted = $users !== null || $permissions !== null || in_array($sort, ['permissions', 'users'], true);
        $values = [];
        if ($counted) {
            // Counts are derived (holders, JSON length), so they are computed once for the organization's roles.
            foreach ((clone $query)->get() as $role) {
                $values[$role->id] = ['users' => $insights->holdersCount($role), 'permissions' => count(array_unique((array) $role->permissions))];
            }
            foreach (['users' => $users, 'permissions' => $permissions] as $key => $filter) {
                if ($filter === null) {
                    continue;
                }
                $keep = array_keys(array_filter($values, fn ($v) => $this->compare($v[$key], $filter['operator'] ?? 'eq', $filter['value'] ?? null)));
                $query->whereIn('id', $keep ?: [0]);
            }
        }

        if (in_array($sort, self::SPECIAL_SORTS, true)) {
            if ($sort === 'default') {
                $query->orderByRaw("CASE WHEN role_type = 'system' THEN 0 ELSE 1 END")
                    ->orderByRaw("CASE name WHEN 'Owner' THEN 0 WHEN 'Admin' THEN 1 WHEN 'Editor' THEN 2 WHEN 'Viewer' THEN 3 ELSE 4 END")
                    ->orderBy('created_at', $order)->orderBy('id', $order);
            } else {
                $key = $sort === 'users' ? 'users' : 'permissions';
                $ids = array_keys($values);
                usort($ids, fn ($a, $b) => ($values[$a][$key] <=> $values[$b][$key]) * ($order === 'desc' ? -1 : 1) ?: $a <=> $b);
                if ($ids) {
                    $cases = collect($ids)->map(fn ($id, $i) => "WHEN {$id} THEN {$i}")->implode(' ');
                    $query->orderByRaw("CASE id {$cases} ELSE ".count($ids).' END');
                }
            }
            $data['params']['sort'] = 'id';
            $data['params']['order'] = 'asc';
        }

        $result = $this->processListQuery($data, $query, true, function (array $rows) use ($insights) {
            return array_map(fn (array $row) => $row + $insights->counts($model = (new RolesModel)->forceFill($row)) + ['holders_preview' => $insights->holderNames($model)], $rows);
        });
        $result['params']['sort'] = $sort;
        $result['params']['order'] = $order;
        $result['kpis'] = $insights->kpis();

        return Helpers::success($result, 'Records fetched successfully');
    }

    /** A numeric filter (eq, neq, gt, gte, lt, lte, between, in, nin) against one count. */
    private function compare(int $actual, string $operator, mixed $value): bool
    {
        $list = array_map('intval', (array) $value);
        $one = (int) ($list[0] ?? 0);

        return match ($operator) {
            'neq' => $actual !== $one,
            'gt' => $actual > $one,
            'gte' => $actual >= $one,
            'lt' => $actual < $one,
            'lte' => $actual <= $one,
            'between' => count($list) === 2 && $actual >= min($list) && $actual <= max($list),
            'in' => in_array($actual, $list, true),
            'nin' => ! in_array($actual, $list, true),
            default => $actual === $one,
        };
    }
}
