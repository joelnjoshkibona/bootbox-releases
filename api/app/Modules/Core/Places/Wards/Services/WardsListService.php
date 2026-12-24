<?php

namespace App\Modules\Core\Places\Wards\Services;

use App\Modules\Core\Places\Wards\WardsModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class WardsListService
{
    use ListServiceTrait;

    protected static array $bulkActions = [];

    protected static array $defaultListFilters = [];

    /**
     * List of columns that can be filtered
     */
    protected static array $filterableFields = ['name', 'code', 'district', 'district_id', 'district_code', 'region_id', 'region_code', 'region', 'id', 'uuid', 'created_at'];

    /**
     * List of columns that can be sorted
     */
    protected static array $sortableFields = ['created_at', 'name', 'code', 'district', 'district_id', 'district_code', 'region_id', 'region_code', 'region', 'id'];

    /**
     * List of relationships and their fields that can be filtered
     * Format: ['relationship' => ['field1', 'field2']]
     */
    protected static array $filterableRelationships = [];

    /**
     * List of relationships to eager load
     */
    protected static array $eagerLoadRelationships = ['creator', 'updater'];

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
        return $this->processBulkAction($data, $query ?? WardsModel::query());
    }

    public function export(array $data, string $format = 'csv', ?Builder $query = null): mixed
    {
        return $this->exportData($data, $query ?? WardsModel::query(), false, $format);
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
        // Put your query object here.
        $processListQuery = $query ?? WardsModel::query();

        $data = $this->processListQuery($data, $processListQuery);

        // Filter fields define the available filters in the frontend list UI.
        // Each entry supports: key (field name), label, type (text|number|date|select|boolean)
        // For 'select' type, include 'options' with an id/name query.
        // Example:
        // $data['filterFields'] = [
        //     ['key' => 'name', 'label' => 'Name', 'type' => 'text'],
        //     ['key' => 'status_id', 'label' => 'Status', 'type' => 'select',
        //      'options' => \App\Modules\Kernel\Content\Statuses\StatusesModel::query()->select(['id', 'name'])->get()],
        //     ['key' => 'created_at', 'label' => 'Created At', 'type' => 'date'],
        // ];
        $data['filterFields'] = [[
            'key' => 'name',
            'label' => 'Name',
            'type' => 'text',
        ],
            [
                'key' => 'code',
                'label' => 'Code',
                'type' => 'text',
            ],
            [
                'key' => 'district',
                'label' => 'District',
                'type' => 'text',
            ],
            [
                'key' => 'district_id',
                'label' => 'District',
                // NOTE: the generator's isForeignKey() fallback treats any
                // `_id`-suffixed column as FK-shaped and would normally emit
                // 'select_paginated' here. That control needs a live
                // 'api_endpoint' to query (see DataTableFilter.vue /
                // ApiSelect2), which is never populated for a column with no
                // real FK target -- district_id is a denormalized snapshot
                // field (no districts table/module exists in this codebase;
                // see WardsEditService's dropped 'exists:districts,id' rule
                // for the same root cause). Left as 'select_paginated' this
                // filter would render a dropdown that fails to load options.
                // Hand-corrected to 'number', matching what this same
                // fallback would produce for a genuinely non-FK bigInteger
                // column. Re-apply this correction if Wards is regenerated
                // again (module.json's filterFields isn't in
                // mergePersistedFields()'s preserved-key list, so a fresh
                // --force will reintroduce 'select_paginated' here).
                'type' => 'number',
            ],
            [
                'key' => 'district_code',
                'label' => 'District Code',
                'type' => 'text',
            ],
            [
                'key' => 'region_id',
                'label' => 'Region',
                // Same root cause and fix as district_id above -- region_id
                // is also a denormalized snapshot field with no real FK
                // target (no regions table/module in this codebase).
                'type' => 'number',
            ],
            [
                'key' => 'region_code',
                'label' => 'Region Code',
                'type' => 'text',
            ],
            [
                'key' => 'region',
                'label' => 'Region',
                'type' => 'text',
            ],
            [
                'key' => 'id',
                'label' => 'ID',
                'type' => 'text',
            ],
            [
                'key' => 'uuid',
                'label' => 'UUID',
                'type' => 'text',
            ],
            [
                'key' => 'created_at',
                'label' => 'Created At',
                'type' => 'date',
            ]];

        return Helpers::success($data, 'Records fetched successfully');
    }
}
