<?php

namespace App\Modules\Kernel\Messages\NotificationSubscriptions\Services;

use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class NotificationSubscriptionsListService
{
    use ListServiceTrait;

    protected static array $bulkActions = [];

    protected static array $defaultListFilters = [];

    /**
     * A subscription with no location_id is a deliberate "applies to all
     * locations" record (see the create form's "All locations" placeholder)
     * — treat it as visible to every location-scoped user, not silently
     * excluded by the default whereIn() location filter.
     */
    protected static bool $locationScopeIncludesNull = true;

    /**
     * List of columns that can be filtered
     */
    protected static array $filterableFields = ['notification_action_id', 'location_id', 'is_active', 'id', 'uuid', 'created_at'];

    /**
     * List of columns that can be sorted
     */
    protected static array $sortableFields = ['created_at', 'notification_action_id', 'location_id', 'is_active', 'id'];

    /**
     * List of relationships and their fields that can be filtered
     * Format: ['relationship' => ['field1', 'field2']]
     */
    protected static array $filterableRelationships = [];

    /**
     * List of relationships to eager load
     */
    protected static array $eagerLoadRelationships = ['action', 'subscriber', 'location', 'creator', 'updater'];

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
        return $this->processBulkAction($data, $query ?? NotificationSubscriptionsModel::query());
    }

    public function export(array $data, string $format = 'csv', ?Builder $query = null): mixed
    {
        return $this->exportData($data, $query ?? NotificationSubscriptionsModel::query(), false, $format);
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
        $processListQuery = $query ?? NotificationSubscriptionsModel::query();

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
            'key' => 'notification_action_id',
            'label' => 'Notification Action',
            'type' => 'select_paginated',
            'api_endpoint' => '/select/NotificationActions',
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
                'key' => 'is_active',
                'label' => 'Is Active',
                'type' => 'select',
                'options' => [[
                    'name' => 'Yes',
                    'id' => '1',
                ], [
                    'name' => 'No',
                    'id' => '0',
                ]],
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
