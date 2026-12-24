<?php

namespace App\Modules\Kernel\System\Queue\Services;

use App\Modules\Kernel\System\Queue\QueueJobTypesModel;
use App\Modules\Kernel\System\Queue\QueueRunRowModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Support\Arr;

/**
 * GET /queue-manager/runs (QueueManager.list): the run history, live and finished runs as one list (the list contract).
 * The status filter decides which table(s) are read: PENDING and RUNNING live in queue_job_runs, COMPLETED and
 * FAILED are archived to queue_job_logs.
 */
class QueueJobRunsListService
{
    use ListServiceTrait;

    protected static array $filterableFields = ['status', 'queue_job_type_id', 'queue', 'channel', 'queued_at', 'request_id', 'uuid'];

    protected static array $sortableFields = ['created_at', 'queued_at', 'started_at', 'completed_at', 'failed_at', 'duration_ms', 'attempts', 'status'];

    protected static array $searchableFields = ['error_message', 'uuid', 'request_id', 'jobType.label', 'jobType.key'];

    protected static array $filterableRelationships = [];

    protected static array $eagerLoadRelationships = ['jobType'];

    protected static bool $locationScopeDisabled = true;

    /** @return array<int, array<string, mixed>> */
    public function filterFields(): array
    {
        return [
            ['key' => 'search', 'label' => 'Search', 'type' => 'text'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => collect(QueueRunPresenter::STATUS_LABELS)
                ->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()->all()],
            ['key' => 'job_type', 'label' => 'Job type', 'type' => 'select', 'options' => QueueJobTypesModel::query()->orderBy('label')->get(['key', 'label'])
                ->map(fn ($type) => ['value' => $type->key, 'label' => $type->label])->all()],
            ['key' => 'queued_at', 'label' => 'Queued', 'type' => 'date'],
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

        // `job_type` (a job type key) is not a column of the history; it narrows by the type's id.
        $filters = $valid['filters'];
        $jobTypes = $this->values(Arr::pull($filters, 'job_type'));
        $valid['filters'] = $filters;

        $query = QueueRunRowModel::history($this->statuses($filters['status'] ?? null));
        if ($jobTypes) {
            $query->whereIn('queue_job_type_id', QueueJobTypesModel::query()->whereIn('key', $jobTypes)->pluck('id'));
        }

        $result = $this->processListQuery($valid, $query);

        return Helpers::success($result, 'Job runs fetched successfully');
    }

    /** The statuses an `eq` / `in` status filter names (null for no filter or one that cannot narrow the tables, like `neq`). */
    private function statuses(mixed $filter): ?array
    {
        $operator = is_array($filter) ? ($filter['operator'] ?? 'eq') : 'eq';
        if (! in_array($operator, ['eq', 'in'], true)) {
            return null;
        }

        return $this->values($filter) ?: null;
    }

    /** @return string[] */
    private function values(mixed $filter): array
    {
        $value = is_array($filter) && array_key_exists('value', $filter) ? $filter['value'] : $filter;

        return array_values(array_filter((array) $value, fn ($v) => is_string($v) && $v !== ''));
    }

    protected function formatDataForExport(array $data): array
    {
        return $data;
    }
}
