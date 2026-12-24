<?php

namespace App\Modules\Kernel\System\Logs\Services;

use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\DB;

/**
 * GET|POST /logs/activity/list (Logs.list, platform only): the activity log of EVERY organization, newest first. The
 * organization's own page is OrganizationActivityListService; this one names the organization of each row.
 */
class LogsListService
{
    use ListServiceTrait;

    protected static array $filterableFields = ['module', 'action', 'message', 'user_id', 'organization_id', 'request_id', 'created_at'];

    protected static array $sortableFields = ['module', 'action', 'message', 'user_id', 'organization_id', 'request_id', 'created_at'];

    protected static array $searchableFields = ['message', 'module', 'action', 'request_id'];

    protected static array $filterableRelationships = [[]];

    protected static array $eagerLoadRelationships = [];

    protected static bool $locationScopeDisabled = true;

    /** Columns of a list row: the old and new data belong to the details. */
    private const LIST_COLUMNS = ['id', 'uuid', 'request_id', 'module', 'action', 'type', 'message', 'user_id', 'organization_id', 'created_at'];

    /** @return array<int, array<string, mixed>> */
    public function filterFields(): array
    {
        $distinct = fn (string $column) => ActivityLogsModel::query()->distinct()->orderBy($column)->pluck($column)->filter()
            ->map(fn ($value) => ['value' => $value, 'label' => $value])->values()->all();

        return [
            ['key' => 'search', 'label' => 'Search', 'type' => 'text'],
            ['key' => 'module', 'label' => 'Module', 'type' => 'select', 'options' => $distinct('module')],
            ['key' => 'action', 'label' => 'Action', 'type' => 'select', 'options' => $distinct('action')],
            ['key' => 'organization_id', 'label' => 'Organization', 'type' => 'select', 'options' => Organizations::query()->orderBy('name')->get(['id', 'name'])
                ->map(fn ($organization) => ['value' => (string) $organization->id, 'label' => $organization->name])->all()],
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
        $processListQuery = ActivityLogsModel::query();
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
        $result = $this->processListQuery($data, ActivityLogsModel::query()->select(self::LIST_COLUMNS), true, function (array $rows) {
            // The logs database is a separate connection: users and organizations come from the main one.
            $users = DB::table('users')->whereIn('id', array_filter(array_unique(array_column($rows, 'user_id'))))->get(['id', 'uuid', 'name', 'email'])->keyBy('id');
            $organizations = DB::table('locations')->whereIn('id', array_filter(array_unique(array_column($rows, 'organization_id'))))->get(['id', 'uuid', 'name'])->keyBy('id');

            return array_map(fn (array $row) => $row + [
                'user' => ($user = $users->get($row['user_id'])) ? (array) $user : null,
                'organization' => ($organization = $organizations->get($row['organization_id'])) ? ['uuid' => $organization->uuid, 'name' => $organization->name] : null,
                'summary' => ActivityLogsPresenter::summary(new ActivityLogsModel($row)),
            ], $rows);
        });

        return Helpers::success($result, 'Records fetched successfully');
    }
}
