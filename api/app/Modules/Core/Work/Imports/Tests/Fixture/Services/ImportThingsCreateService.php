<?php

namespace App\Modules\Core\Work\Imports\Tests\Fixture\Services;

use App\Modules\Core\Work\Imports\Tests\Fixture\ImportThingsModel;
use App\Platform\Rules\AccessibleLocation;
use App\Platform\Services\BaseService;

class ImportThingsCreateService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return [
            'name' => ['required', 'string', 'max:100', 'unique:import_things,name'],
            'kind' => ['nullable', 'in:small,large'],
            'owner_id' => ['nullable', 'integer', 'exists:users,id'],
            'location_id' => ['required', 'integer', 'exists:locations,id', new AccessibleLocation],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function process(array $valid, array $params): array
    {
        return $this->ok(ImportThingsModel::query()->create($valid + ['created_by_id' => $this->user()]), 'Created', 201);
    }
}
