<?php

namespace App\Modules\Kernel\System\Logs\Services;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * GET|POST /activity/list (ActivityLogs.list): the CURRENT organization's activity log, newest first. Always narrowed by
 * activity_logs.organization_id; rows of other organizations and the platform's own (NULL) never appear.
 */
class OrganizationActivityListService
{
    use ListServiceTrait;

    protected static array $filterableFields = ['module', 'action', 'user_id', 'created_at'];

    protected static array $sortableFields = ['module', 'action', 'user_id', 'created_at'];

    protected static array $searchableFields = ['message', 'module', 'action'];

    protected static array $filterableRelationships = [];

    protected static array $eagerLoadRelationships = [];

    protected static bool $locationScopeDisabled = true;

    /** The organization's rows: nothing at all when no organization is current. */
    public function scope(): Builder
    {
        $organizationId = CurrentOrganization::instance()->id();

        return $organizationId === null
            ? ActivityLogsModel::query()->whereRaw('1 = 0')
            : ActivityLogsModel::query()->where('organization_id', $organizationId);
    }

    /** @return array<int, array<string, mixed>> */
    public function filterFields(): array
    {
        $options = fn (string $column, callable $label) => $this->scope()->reorder()->distinct()->orderBy($column)->pluck($column)
            ->filter()->map(fn ($value) => ['value' => $value, 'label' => $label($value)])->values()->all();

        return [
            ['key' => 'search', 'label' => 'Search', 'type' => 'text'],
            ['key' => 'module', 'label' => 'Record type', 'type' => 'select', 'options' => $options('module', fn ($m) => ActivityLogsPresenter::moduleLabel($m))],
            ['key' => 'action', 'label' => 'Action', 'type' => 'select', 'options' => $options('action', fn ($a) => ucfirst($a))],
            ['key' => 'user_id', 'label' => 'Who', 'type' => 'select_paginated', 'module' => 'Users'],
            ['key' => 'created_at', 'label' => 'When', 'type' => 'date'],
        ];
    }

    public function execute(array $data): array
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

        $result = $this->processListQuery($valid, $this->scope(), true, function (array $rows) {
            $users = DB::table('users')->whereIn('id', array_filter(array_unique(array_column($rows, 'user_id'))))->get(['id', 'uuid', 'name'])->keyBy('id');
            $models = ActivityLogsModel::query()->whereIn('id', array_column($rows, 'id'))->get()->keyBy('id');

            return array_map(fn (array $row) => $this->present($models->get($row['id']), $users->get($row['user_id'])), $rows);
        });

        return Helpers::success($result, 'Records fetched successfully');
    }

    /** One list row: what happened, to what, by whom, when. No request ids or raw data (those belong to the platform logs). */
    public function present(ActivityLogsModel $log, ?object $user): array
    {
        return [
            'uuid' => $log->uuid,
            'module' => $log->module,
            'module_label' => ActivityLogsPresenter::moduleLabel((string) $log->module),
            'action' => $log->action,
            'icon' => ActivityLogsPresenter::icon((string) $log->action),
            'summary' => ActivityLogsPresenter::summary($log),
            'what' => ActivityLogsPresenter::what($log),
            'message' => $log->message,
            'user' => $user ? ['uuid' => $user->uuid, 'name' => $user->name] : null,
            'created_at' => $log->created_at?->toIso8601String(),
        ];
    }

    protected function formatDataForExport(array $data): array
    {
        return $data;
    }
}
