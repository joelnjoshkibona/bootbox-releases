<?php

namespace App\Modules\Kernel\Places\Locations\Services;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class LocationsListService
{
    use ListServiceTrait;

    protected static array $bulkActions = [];

    protected static array $defaultListFilters = [];

    /**
     * List of columns that can be filtered
     */
    protected static array $filterableFields = ['name', 'code', 'location_type_id', 'parent_id', 'status_id', 'region', 'id', 'uuid', 'created_at'];

    /**
     * List of columns that can be sorted
     */
    protected static array $sortableFields = ['created_at', 'name', 'code', 'location_type_id', 'parent_id', 'status_id', 'id'];

    /**
     * List of relationships and their fields that can be filtered
     * Format: ['relationship' => ['field1', 'field2']]
     */
    protected static array $filterableRelationships = [];

    /**
     * List of relationships to eager load
     */
    protected static array $eagerLoadRelationships = ['locationType', 'parent', 'status', 'creator', 'updater'];

    /**
     * Columns the `search` filter matches; a dotted entry searches a relation's column.
     */
    protected static array $searchableFields = ['name', 'code'];

    /**
     * The filter fields the list UI offers: `search` first, short fixed sets as
     * `select`, anything that grows as `select_paginated` over its module's /select endpoint.
     *
     * @return array<int, array<string, mixed>>
     */
    public function filterFields(): array
    {
        $types = LocationTypesModel::query()->orderBy('id')->get(['id', 'name'])->map(fn ($t) => ['id' => $t->id, 'name' => str($t->name)->lower()->ucfirst()->value()]);
        $regions = LocationsModel::query()->whereNotNull('region')->where('region', '!=', '')->distinct()->orderBy('region')->pluck('region')->map(fn ($r) => ['id' => $r, 'name' => $r]);

        return [
            ['key' => 'search', 'label' => 'Search', 'type' => 'text'],
            ['key' => 'location_type_id', 'label' => 'Type', 'type' => 'select', 'options' => $types],
            ['key' => 'status_id', 'label' => 'Status', 'type' => 'select', 'options' => StatusesModel::query()->whereIn('id', [StatusesModel::ACTIVE, StatusesModel::INACTIVE])->select(['id', 'name'])->get()],
            ...($regions->isNotEmpty() ? [['key' => 'region', 'label' => 'Region', 'type' => 'select', 'options' => $regions]] : []),
            ['key' => 'users', 'label' => 'Users here', 'type' => 'number'],
            ['key' => 'parent_id', 'label' => 'Parent', 'type' => 'select_paginated', 'module' => 'Locations', 'below' => true],
            ['key' => 'created_at', 'label' => 'Created', 'type' => 'date'],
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
        return $this->processBulkAction($data, $query ?? LocationsModel::query());
    }

    public function export(array $data, string $format = 'csv', ?Builder $query = null): mixed
    {
        return $this->exportData($data, $query ?? LocationsModel::query(), false, $format);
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
                'params.tree' => ['nullable'],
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
        // The Locations screen asks for the whole tree at once (params[tree]=1).
        if (filter_var($data['params']['tree'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            return Helpers::success(app(LocationsTreeService::class)->build($data), 'Records fetched successfully');
        }

        // Put your query object here.
        // A user sees their own locations and everything below them; the top of the tree sees all.
        $processListQuery = ($query ?? LocationsModel::query())->whereIn('locations.id', LocationsAccess::visibleIds() ?: [0]);

        $data = $this->processListQuery($data, $processListQuery);

        return Helpers::success($data, 'Records fetched successfully');
    }
}
