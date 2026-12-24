<?php

namespace App\Modules\Kernel\Messages\Notifications\Services;

use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class NotificationsListService
{
    use ListServiceTrait;

    protected static array $bulkActions = [];

    protected static array $defaultListFilters = [];

    /**
     * List of columns that can be filtered
     */
    protected static array $filterableFields = ['recipient_user_id', 'recipient_email', 'notification_action_id', 'template_code', 'channel', 'location_id', 'subject', 'status_id', 'dispatch_status', 'queued_at', 'sent_at', 'read_at', 'failed_at', 'bounced_at', 'attempt_count', 'id', 'uuid', 'created_at'];

    /**
     * List of columns that can be sorted
     */
    protected static array $sortableFields = ['created_at', 'recipient_user_id', 'recipient_email', 'notification_action_id', 'template_code', 'channel', 'location_id', 'subject', 'status_id', 'dispatch_status', 'queued_at', 'sent_at', 'read_at', 'failed_at', 'bounced_at', 'attempt_count', 'id'];

    /**
     * List of relationships and their fields that can be filtered
     * Format: ['relationship' => ['field1', 'field2']]
     */
    protected static array $filterableRelationships = [];

    /**
     * List of relationships to eager load
     */
    protected static array $eagerLoadRelationships = ['action', 'recipient', 'location', 'status', 'creator', 'updater'];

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
        return $this->processBulkAction($data, $query ?? NotificationsModel::query());
    }

    public function export(array $data, string $format = 'csv', ?Builder $query = null): mixed
    {
        return $this->exportData($data, $query ?? NotificationsModel::query(), false, $format);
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
                'my' => ['nullable', 'boolean'],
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
     * Notification recipients aren't inherently location-scoped the way
     * location-owned records are — a notification's location_id is
     * frequently null (system-wide events) and the framework-wide
     * consolidated/single/multiple location filters use whereIn(...),
     * which never matches NULL, silently hiding those rows. Overriding
     * this as a no-op keeps location filtering out of this one list
     * endpoint without touching the shared LocationContextService that
     * every other location_id-bearing module still relies on.
     */
    protected function applyLocationFiltering(Builder $query, array $data): void
    {
        // Intentionally no-op — see docblock above.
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
        $processListQuery = $query ?? NotificationsModel::query();

        // 'my' scopes the admin log endpoint down to "my own notifications" —
        // this is what MyNotificationsPage.vue relies on via ?my=1, rather
        // than needing a second, duplicate endpoint.
        if (! empty($data['my'])) {
            $processListQuery->where('recipient_user_id', Auth::id());
        }
        if (! empty($data['filters']['date_from'])) {
            $processListQuery->whereDate('created_at', '>=', $data['filters']['date_from']);
        }
        if (! empty($data['filters']['date_to'])) {
            $processListQuery->whereDate('created_at', '<=', $data['filters']['date_to']);
        }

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
            'key' => 'recipient_user_id',
            'label' => 'Recipient User',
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
                'key' => 'recipient_email',
                'label' => 'Recipient Email',
                'type' => 'text',
            ],
            [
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
                'key' => 'template_code',
                'label' => 'Template Code',
                'type' => 'text',
            ],
            [
                'key' => 'channel',
                'label' => 'Channel',
                'type' => 'text',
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
                'key' => 'subject',
                'label' => 'Subject',
                'type' => 'text',
            ],
            [
                'key' => 'status_id',
                'label' => 'Status',
                'type' => 'select_paginated',
                'api_endpoint' => '/select/Statuses',
                'search_param' => 'search',
                'id_search_param' => 'id',
                'per_page' => '20',
                'multiple' => '1',
                'paginate' => '1',
                'option_label' => 'name',
                'option_value' => 'id',
            ],
            [
                'key' => 'dispatch_status',
                'label' => 'Dispatch Status',
                'type' => 'text',
            ],
            [
                'key' => 'queued_at',
                'label' => 'Queued',
                'type' => 'date',
            ],
            [
                'key' => 'sent_at',
                'label' => 'Sent',
                'type' => 'date',
            ],
            [
                'key' => 'read_at',
                'label' => 'Read',
                'type' => 'date',
            ],
            [
                'key' => 'failed_at',
                'label' => 'Failed',
                'type' => 'date',
            ],
            [
                'key' => 'bounced_at',
                'label' => 'Bounced',
                'type' => 'date',
            ],
            [
                'key' => 'attempt_count',
                'label' => 'Attempt Count',
                'type' => 'number',
            ],
            [
                'key' => 'date_from',
                'label' => 'From',
                'type' => 'date',
            ],
            [
                'key' => 'date_to',
                'label' => 'To',
                'type' => 'date',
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
