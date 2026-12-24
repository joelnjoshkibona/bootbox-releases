<?php

namespace App\Modules\Kernel\System\Logs\Services;

use App\Modules\Kernel\System\Logs\RequestLogsModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class RequestLogsListService
{
    use ListServiceTrait;

    protected static array $filterableFields = ['url', 'method', 'response_status', 'ip_address', 'user_id', 'duration', 'request_id', 'created_at'];

    protected static array $sortableFields = ['url', 'method', 'response_status', 'ip_address', 'user_id', 'duration', 'created_at'];

    protected static array $searchableFields = ['url', 'route_name', 'ip_address', 'request_id'];

    protected static array $filterableRelationships = [[]];

    protected static array $eagerLoadRelationships = [];

    /** Columns of a list row: headers, payload and the response body belong to the details. */
    private const LIST_COLUMNS = ['id', 'uuid', 'request_id', 'method', 'url', 'route_name', 'response_status', 'duration', 'ip_address', 'user_id', 'created_at'];

    /** The status classes the `status_class` filter offers: 2xx, 3xx, 4xx, 5xx. */
    private const STATUS_CLASSES = ['2xx' => 2, '3xx' => 3, '4xx' => 4, '5xx' => 5];

    /** @return array<int, array<string, mixed>> */
    public function filterFields(): array
    {
        return [
            ['key' => 'search', 'label' => 'Search', 'type' => 'text'],
            ['key' => 'method', 'label' => 'Method', 'type' => 'select', 'options' => collect(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'])->map(fn ($m) => ['value' => $m, 'label' => $m])->all()],
            ['key' => 'status_class', 'label' => 'Status', 'type' => 'select', 'options' => collect(self::STATUS_CLASSES)->map(fn ($digit, $class) => ['value' => $class, 'label' => $class])->values()->all()],
            ['key' => 'url', 'label' => 'URL', 'type' => 'text'],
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
        $processListQuery = RequestLogsModel::query();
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
        // `status_class` (2xx, 3xx, 4xx, 5xx) is not a column: it narrows response_status to the hundred.
        $filters = $data['filters'] ?? [];
        $classFilter = Arr::pull($filters, 'status_class');
        $data['filters'] = $filters;
        $classes = array_values(array_filter((array) (is_array($classFilter) && array_key_exists('value', $classFilter) ? $classFilter['value'] : $classFilter), fn ($class) => isset(self::STATUS_CLASSES[$class])));

        $query = RequestLogsModel::query()->select(self::LIST_COLUMNS);
        if ($classes) {
            $query->where(function ($q) use ($classes) {
                foreach ($classes as $class) {
                    $q->orWhereBetween('response_status', [self::STATUS_CLASSES[$class] * 100, self::STATUS_CLASSES[$class] * 100 + 99]);
                }
            });
        }

        $data = $this->processListQuery($data, $query, true, function (array $rows) {
            // The logs database is a separate connection: users come from the main one.
            $users = DB::table('users')->whereIn('id', array_filter(array_unique(array_column($rows, 'user_id'))))->get(['id', 'uuid', 'name', 'email'])->keyBy('id');

            return array_map(fn (array $row) => $row + ['user' => ($user = $users->get($row['user_id'])) ? (array) $user : null], $rows);
        });

        return Helpers::success($data, 'Records fetched successfully');
    }
}
