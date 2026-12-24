<?php

namespace App\Modules\Kernel\System\Settings\Services;

use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;

/**
 * Paginated, filterable list of all settings — intended for admin inspection.
 * The primary UI uses app(SettingsGroupService::class)->executeGroups() instead.
 */
class SettingsListService
{
    use ListServiceTrait;

    protected static array $filterableFields = [
        'key', 'group', 'label', 'type',
        'is_public', 'is_readonly', 'is_env_backed',
    ];

    protected static array $sortableFields = [
        'key', 'group', 'label', 'type', 'sort_order', 'created_at',
    ];

    protected static array $filterableRelationships = [[]];

    protected static array $eagerLoadRelationships = ['creator', 'updater'];

    public function execute(array $data, bool $export = false): array
    {
        $data['params'] = $data['params'] ?? [];
        $data['filters'] = $data['filters'] ?? [];

        $validData = $this->validateData($data);

        return $export ? $this->export($validData) : $this->process($validData);
    }

    public function export(array $data): mixed
    {
        $query = SettingsModel::query();
        $data = $this->exportData($data, $query, false);

        return Helpers::success($data, __('messages.exported', ['resource' => 'Records']));
    }

    protected function formatDataForExport(array $data): array
    {
        return $data;
    }

    protected function validateData(array $data): array
    {
        return validator($data, [
            'filters' => ['nullable', 'array'],
            'params' => ['nullable', 'array'],
            'params.page' => ['nullable', 'integer'],
            'params.per_page' => ['nullable', 'integer'],
            'params.sort' => ['nullable', 'string'],
            'params.order' => ['nullable', 'string'],
        ])->validate();
    }

    protected function process(array $data): array
    {
        $query = SettingsModel::query();
        $data = $this->processListQuery($data, $query);
        $data['filterFields'] = [
            ['key' => 'key',           'label' => 'Key',        'type' => 'text'],
            ['key' => 'group',         'label' => 'Group',      'type' => 'text'],
            ['key' => 'label',         'label' => 'Label',      'type' => 'text'],
            ['key' => 'type',          'label' => 'Type',       'type' => 'text'],
            ['key' => 'is_public',     'label' => 'Public',     'type' => 'checkbox'],
            ['key' => 'is_readonly',   'label' => 'Read-only',  'type' => 'checkbox'],
            ['key' => 'is_env_backed', 'label' => 'Env Backed', 'type' => 'checkbox'],
        ];

        return Helpers::success($data, __('messages.list_retrieved', ['resource' => 'Records']));
    }
}
