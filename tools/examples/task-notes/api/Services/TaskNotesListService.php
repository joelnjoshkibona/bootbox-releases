<?php

namespace App\Modules\Custom\Work\TaskNotes\Services;

use App\Modules\Custom\Work\TaskNotes\TaskNotesModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

/** The list contract: allowlisted filters and sorts, search, pages, counts and exports, in the user's organization. */
class TaskNotesListService
{
    use ListServiceTrait;

    protected static array $filterableFields = ['title', 'task_id', 'created_at', 'uuid', 'id'];

    protected static array $sortableFields = ['created_at', 'title', 'id'];

    protected static array $searchableFields = ['title', 'body'];

    protected static array $eagerLoadRelationships = ['creator', 'task:id,uuid,name'];

    /** Batch mode: each key runs TaskNotes{Key}Service per row; empty until the module has one. */
    protected static array $bulkActions = [];

    /** The filters the list page offers; the first is always the search. */
    public function filterFields(): array
    {
        return [
            ['key' => 'search', 'label' => 'Search', 'type' => 'text'],
            ['key' => 'title', 'label' => 'Title', 'type' => 'text'],
            ['key' => 'task_id', 'label' => 'Task', 'type' => 'select_paginated', 'module' => 'Tasks'],
            ['key' => 'created_at', 'label' => 'Created', 'type' => 'date'],
        ];
    }

    /** Batch mode over the ticked rows or All that match. */
    public function execute_bulkAction(array $data, ?Builder $query = null): array
    {
        return $this->processBulkAction($data, $query ?? TaskNotesModel::query());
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
            return $this->exportData($valid, $query ?? TaskNotesModel::query(), false, $format);
        }
        $rows = $this->processListQuery($valid, $query ?? TaskNotesModel::query());
        $rows['filterFields'] = $this->declaredFilterFields();

        return Helpers::success($rows, 'Records fetched successfully');
    }
}
