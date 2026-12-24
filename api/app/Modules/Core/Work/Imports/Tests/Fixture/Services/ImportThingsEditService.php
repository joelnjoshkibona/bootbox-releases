<?php

namespace App\Modules\Core\Work\Imports\Tests\Fixture\Services;

use App\Modules\Core\Work\Imports\Tests\Fixture\ImportThingsModel;
use App\Platform\Rules\AccessibleLocation;
use App\Platform\Services\BaseService;

class ImportThingsEditService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'kind' => ['sometimes', 'nullable', 'in:small,large'],
            'owner_id' => ['sometimes', 'nullable', 'integer', 'exists:users,id'],
            'location_id' => ['sometimes', 'required', 'integer', 'exists:locations,id', new AccessibleLocation],
            'notes' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    protected function process(array $valid, array $params): array
    {
        $record = ImportThingsModel::query()->where('uuid', $params['uuid'])->firstOrFail();
        unset($valid['uuid']);
        $record->update($valid);

        return $this->ok($record->fresh(), 'Updated');
    }
}
