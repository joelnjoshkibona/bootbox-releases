<?php

namespace App\Modules\Core\Approvals\Requests\Services;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

/**
 * Not served by a route: /requests/list is RequestsInboxService. Kept because LocationContextService reads this
 * class's $locationScopeIncludesNull (by the {Module}ListService naming convention), so opening one request treats
 * a NULL location_id the same way the inbox does.
 */
class RequestsListService
{
    use ListServiceTrait;

    protected static array $bulkActions = [];

    protected static array $defaultListFilters = [];

    /**
     * List of columns that can be filtered
     */
    protected static array $filterableFields = ['number', 'request_type_id', 'requester_id', 'location_id', 'amount', 'status', 'current_step', 'id', 'uuid', 'created_at'];

    /**
     * List of columns that can be sorted
     */
    protected static array $sortableFields = ['created_at', 'number', 'request_type_id', 'requester_id', 'location_id', 'amount', 'status', 'current_step', 'id'];

    /**
     * List of relationships and their fields that can be filtered
     * Format: ['relationship' => ['field1', 'field2']]
     */
    protected static array $filterableRelationships = [];

    /**
     * List of relationships to eager load
     */
    protected static array $eagerLoadRelationships = ['requestType', 'requester', 'location', 'creator', 'updater'];

    /**
     * `location_id` is nullable for this module -- NULL means "applies
     * everywhere", so it must stay visible under location-scoped list
     * queries rather than being silently excluded by whereIn()'s
     * NULL-never-matches semantics.
     */
    protected static bool $locationScopeIncludesNull = true;

    /**
     * Get a paginated list of items
     *
     * @param  array  $data  Request data
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a delegation
     *                               service forcing a parent-record filter). Defaults to a fresh, unscoped
     *                               query when omitted — every existing caller keeps its current behavior.
     * @param  callable|null  $enrich  fn (array $rows, array $data): array — adds fields to the
     *                                 rows of this page and of exports; must return one row per row. Define it in a
     *                                 hand-owned service, never in this file (regenerated wholesale on --force).
     *                                 Custom view = pre-scoped $query + this enricher; aggregates via
     *                                 $this->scopedQuery()/listCounts(). A consuming app's ListServiceTrait older
     *                                 than this seam ignores this extra argument.
     * @return array Paginated results
     */
    public function execute(array $data, bool $export = false, string $format = 'csv', ?Builder $query = null, ?callable $enrich = null): mixed
    {
        // Initialize params array if not provided
        $data['params'] = $data['params'] ?? [];
        $data['filters'] = $data['filters'] ?? [];

        $validData = $this->validateData($data);

        if ($export) {
            return $this->export($validData, $format, $query, $enrich);
        } else {
            return $this->process($validData, $query, $enrich);
        }
    }

    /**
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a delegation
     *                               service forcing a parent-record filter). Defaults to a fresh, unscoped
     *                               query when omitted — every existing caller keeps its current behavior.
     */
    public function execute_bulkAction(array $data, ?Builder $query = null): array
    {
        return $this->processBulkAction($data, $query ?? RequestsModel::query());
    }

    public function export(array $data, string $format = 'csv', ?Builder $query = null, ?callable $enrich = null): mixed
    {
        return $this->exportData($data, $query ?? RequestsModel::query(), false, $format, $enrich);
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
    protected function process(array $data, ?Builder $query = null, ?callable $enrich = null): array
    {
        // Put your query object here.
        $processListQuery = $query ?? RequestsModel::query();

        $data = $this->processListQuery($data, $processListQuery, true, $enrich);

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
            'key' => 'number',
            'label' => 'Number',
            'type' => 'text',
        ],
            [
                'key' => 'request_type_id',
                'label' => 'Request Type',
                'type' => 'select_paginated',
                'api_endpoint' => '/select/RequestTypes',
                'search_param' => 'search',
                'id_search_param' => 'id',
                'per_page' => '20',
                'multiple' => '1',
                'paginate' => '1',
                'option_label' => 'name',
                'option_value' => 'id',
            ],
            [
                'key' => 'requester_id',
                'label' => 'Requester',
                'type' => 'select_paginated',
                'api_endpoint' => '/select/Users',
                'search_param' => 'search',
                'id_search_param' => 'id',
                'per_page' => '20',
                'multiple' => '1',
                'paginate' => '1',
                'option_label' => 'name',
                'option_value' => 'id',
            ],
            [
                'key' => 'location_id',
                'label' => 'Location',
                'type' => 'select_paginated',
                'api_endpoint' => '/select/Locations',
                'search_param' => 'search',
                'id_search_param' => 'id',
                'per_page' => '20',
                'multiple' => '1',
                'paginate' => '1',
                'option_label' => 'name',
                'option_value' => 'id',
            ],
            [
                'key' => 'amount',
                'label' => 'Amount',
                'type' => 'number',
            ],
            [
                'key' => 'status',
                'label' => 'Status',
                'type' => 'text',
            ],
            [
                'key' => 'current_step',
                'label' => 'Current Step',
                'type' => 'number',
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
