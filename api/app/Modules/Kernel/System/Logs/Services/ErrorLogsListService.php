<?php

namespace App\Modules\Kernel\System\Logs\Services;

use App\Modules\Kernel\System\Logs\ErrorLogsModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;

class ErrorLogsListService
{
    use ListServiceTrait;

    protected static array $filterableFields = ['module', 'action', 'message', 'request_id', 'created_at'];

    protected static array $sortableFields = ['module', 'action', 'message', 'request_id', 'created_at'];

    protected static array $searchableFields = ['message', 'module', 'action', 'request_id'];

    /** Columns of a list row: the stack trace and context belong to the details. */
    private const LIST_COLUMNS = ['id', 'uuid', 'request_id', 'module', 'action', 'message', 'created_at'];

    protected static array $filterableRelationships = [[]];

    protected static array $eagerLoadRelationships = [];

    /** @return array<int, array<string, mixed>> */
    public function filterFields(): array
    {
        $distinct = fn (string $column) => ErrorLogsModel::query()->distinct()->orderBy($column)->pluck($column)->filter()
            ->map(fn ($value) => ['value' => $value, 'label' => $value])->values()->all();

        return [
            ['key' => 'search', 'label' => 'Search', 'type' => 'text'],
            ['key' => 'module', 'label' => 'Module', 'type' => 'select', 'options' => $distinct('module')],
            ['key' => 'request_id', 'label' => 'Request ID', 'type' => 'text'],
            ['key' => 'created_at', 'label' => 'When', 'type' => 'date'],
        ];
    }

    public function execute(array $data, bool $export = false): array
    {
        $data['params'] = $data['params'] ?? [];
        $data['filters'] = $data['filters'] ?? [];

        $validData = $this->validateData($data);

        if ($export) {
            return $this->export($validData);
        } else {
            return $this->process($validData);
        }
    }

    public function export(array $data, string $format = 'csv'): mixed
    {
        $processListQuery = ErrorLogsModel::query();
        $data = $this->exportData($data, $processListQuery, false);

        return Helpers::success($data, 'Records exported successfully');
    }

    protected function formatDataForExport(array $data): array
    {
        return $data;
    }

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
            ]
        )->validate();
    }

    protected function process(array $data): array
    {
        $data = $this->processListQuery($data, ErrorLogsModel::query()->select(self::LIST_COLUMNS));

        return Helpers::success($data, 'Records fetched successfully');
    }
}
