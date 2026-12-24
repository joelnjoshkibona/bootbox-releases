<?php

namespace App\Modules\Kernel\System\ScheduledTasks\Services;

use App\Modules\Kernel\System\ScheduledTasks\ScheduledTaskRunsModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;

/**
 * GET /scheduled-tasks/runs (ScheduledTasks.list): the run history of the cron schedule, newest first (the list
 * contract). A single table, unlike the queue's live/archive split: tasks fire once a minute and finish in seconds.
 */
class ScheduledTaskRunsListService
{
    use ListServiceTrait;

    protected static array $filterableFields = ['status', 'task_type', 'task_key', 'started_at', 'created_at'];

    protected static array $sortableFields = ['created_at', 'started_at', 'completed_at', 'duration_ms', 'status', 'task_key', 'task_type'];

    protected static array $searchableFields = ['task_key', 'error_message', 'output'];

    protected static array $filterableRelationships = [];

    protected static array $eagerLoadRelationships = [];

    protected static bool $locationScopeDisabled = true;

    /** @return array<int, array<string, mixed>> */
    public function filterFields(): array
    {
        $options = fn (array $labels) => collect($labels)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all();

        return [
            ['key' => 'search', 'label' => 'Search', 'type' => 'text'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => $options(ScheduledTaskRunPresenter::STATUS_LABELS)],
            ['key' => 'task_type', 'label' => 'Type', 'type' => 'select', 'options' => $options(ScheduledRunSources::labels())],
            ['key' => 'task_key', 'label' => 'Task', 'type' => 'text'],
            ['key' => 'started_at', 'label' => 'Started', 'type' => 'date'],
        ];
    }

    public function execute(array $data = []): array
    {
        $data['params'] = $data['params'] ?? [];
        $data['filters'] = $data['filters'] ?? [];
        $valid = validator($data, [
            'filters' => ['nullable', 'array'],
            'params' => ['nullable', 'array'],
            'params.page' => ['nullable', 'integer'],
            'params.per_page' => ['nullable', 'integer'],
            'params.sort' => ['nullable', 'string'],
            'params.order' => ['nullable', 'string'],
            'params.paginate' => ['nullable'],
        ])->validate();

        $result = $this->processListQuery($valid, ScheduledTaskRunsModel::query(), true, function (array $rows) {
            $runs = ScheduledTaskRunsModel::query()->whereIn('id', array_column($rows, 'id'))->get()->keyBy('id');
            $presented = collect(ScheduledTaskRunPresenter::rows($runs))->keyBy('id');

            return array_map(fn (array $row) => $presented[$row['id']], $rows);
        });

        return Helpers::success($result, 'Scheduled task runs fetched successfully');
    }

    protected function formatDataForExport(array $data): array
    {
        return $data;
    }
}
