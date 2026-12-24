<?php

namespace App\Modules\Kernel\System\Logs\Services;

use App\Modules\Kernel\System\Logs\LogArchivesModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;

/** GET|POST /logs/archives/list (Logs.list, platform only): the archive files, newest month first. */
class LogArchivesListService
{
    use ListServiceTrait;

    protected static array $filterableFields = ['log', 'month'];

    protected static array $sortableFields = ['month', 'log', 'rows', 'bytes', 'created_at'];

    protected static array $searchableFields = ['month', 'log'];

    protected static array $filterableRelationships = [[]];

    protected static array $eagerLoadRelationships = [];

    protected static bool $locationScopeDisabled = true;

    /** @return array<int, array<string, mixed>> */
    public function filterFields(): array
    {
        return [
            ['key' => 'search', 'label' => 'Search', 'type' => 'text'],
            ['key' => 'log', 'label' => 'Log', 'type' => 'select', 'options' => [
                ['value' => 'requests', 'label' => 'Requests'], ['value' => 'sign_ins', 'label' => 'Sign-ins'],
                ['value' => 'errors', 'label' => 'Errors'], ['value' => 'app', 'label' => 'Technical lines'],
                ['value' => 'jobs', 'label' => 'Background jobs'], ['value' => 'scheduled', 'label' => 'Scheduled tasks'],
            ]],
        ];
    }

    public function execute(array $data): array
    {
        $data = validator(['params' => $data['params'] ?? [], 'filters' => $data['filters'] ?? []] + $data, [
            'filters' => ['nullable', 'array'],
            'params' => ['nullable', 'array'],
            'params.page' => ['nullable', 'integer'],
            'params.per_page' => ['nullable', 'integer'],
            'params.sort' => ['nullable', 'string'],
            'params.order' => ['nullable', 'string'],
        ])->validate();

        return Helpers::success($this->processListQuery($data, LogArchivesModel::query()), 'Records fetched successfully');
    }
}
