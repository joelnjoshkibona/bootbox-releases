<?php

namespace App\Modules\Custom\Work\Tasks\Services;

use App\Modules\Custom\Work\Tasks\TasksModel;
use App\Modules\Kernel\System\WorkflowStatuses\WorkflowStatuses;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

/** The list contract: allowlisted filters and sorts, search, pages, counts and exports, in the user's organization. */
class TasksListService
{
    use ListServiceTrait;

    protected static array $filterableFields = ['name', 'task_status_id', 'assignee_id', 'location_id', 'due_date', 'created_at', 'uuid', 'id'];

    protected static array $sortableFields = ['created_at', 'due_date', 'name', 'id'];

    protected static array $searchableFields = ['name', 'description'];

    protected static array $eagerLoadRelationships = ['creator', 'assignee:id,uuid,name', 'location:id,uuid,name'];

    /** Batch mode: each key runs Tasks{Key}Service per row; empty until the module has one. */
    protected static array $bulkActions = [];

    /** The filters the list page offers; the first is always the search. */
    public function filterFields(): array
    {
        return [
            ['key' => 'search', 'label' => 'Search', 'type' => 'text'],
            ['key' => 'name', 'label' => 'Name', 'type' => 'text'],
            ['key' => 'task_status_id', 'label' => 'Status', 'type' => 'select', 'options' => app(WorkflowStatuses::class)->rows('task')->map(fn ($s) => ['value' => $s->id, 'label' => $s->label])->values()->all()],
            ['key' => 'assignee_id', 'label' => 'Assignee', 'type' => 'select_paginated', 'module' => 'Users'],
            ['key' => 'location_id', 'label' => 'Location', 'type' => 'select_paginated', 'module' => 'Locations'],
            ['key' => 'due_date', 'label' => 'Due', 'type' => 'date'],
            ['key' => 'created_at', 'label' => 'Created', 'type' => 'date'],
        ];
    }

    /** Batch mode over the ticked rows or All that match. */
    public function execute_bulkAction(array $data, ?Builder $query = null): array
    {
        return $this->processBulkAction($data, $query ?? TasksModel::query());
    }

    public function execute(array $data, bool $export = false, string $format = 'csv', ?Builder $query = null): mixed
    {
        $valid = validator($data, [
            'filters' => ['nullable', 'array'],
            'params' => ['nullable', 'array'],
            'params.page' => ['nullable', 'integer'],
            'params.per_page' => ['nullable', 'integer'],
            'params.sort' => ['nullable', 'string'],
            'params.order' => ['nullable', 'string'],
        ])->validate() + ['filters' => [], 'params' => []];

        if ($export) {
            return $this->exportData($valid, $query ?? TasksModel::query(), false, $format);
        }
        $rows = $this->processListQuery($valid, $query ?? TasksModel::query());
        $rows['filterFields'] = $this->declaredFilterFields();

        return Helpers::success($rows, 'Records fetched successfully');
    }
}
