<?php

namespace App\Modules\Kernel\Messages\NotificationActions\Services;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class NotificationActionsListService
{
    use ListServiceTrait;

    protected static array $bulkActions = [];

    protected static array $defaultListFilters = [];

    /**
     * List of columns that can be filtered
     *
     * Curated subset (not every column) — matches this module's original,
     * hand-picked filter surface rather than the generator's newer
     * default-everything-filterable list. See Open Questions in the port
     * report for why this was kept instead of the wider default.
     */
    protected static array $filterableFields = ['action_key', 'label', 'module', 'is_active', 'id', 'uuid'];

    /**
     * List of columns that can be sorted
     */
    protected static array $sortableFields = ['action_key', 'label', 'module', 'is_active', 'created_at', 'id'];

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
        return $this->processBulkAction($data, $query ?? NotificationActionsModel::query());
    }

    public function export(array $data, string $format = 'csv', ?Builder $query = null): mixed
    {
        return $this->exportData($data, $query ?? NotificationActionsModel::query(), false, $format);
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
        $processListQuery = $query ?? NotificationActionsModel::query();

        $data = $this->processListQuery($data, $processListQuery);

        // Curated 5-entry filter surface — the module's original, hand-picked
        // set rather than the generator's newer default-everything list.
        $data['filterFields'] = [
            ['key' => 'action_key', 'label' => 'Action Key', 'type' => 'text'],
            ['key' => 'label',      'label' => 'Label',      'type' => 'text'],
            ['key' => 'module',     'label' => 'Module',     'type' => 'text'],
            ['key' => 'is_active',  'label' => 'Active',     'type' => 'checkbox'],
            ['key' => 'id',         'label' => 'ID',         'type' => 'text'],
        ];

        return Helpers::success($data, 'Records fetched successfully');
    }
}
