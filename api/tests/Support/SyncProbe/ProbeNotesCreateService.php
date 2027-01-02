<?php

namespace Tests\Support\SyncProbe;

use App\Platform\Services\BaseService;

class ProbeNotesCreateService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return ['name' => ['required', 'string', 'max:50'], 'location_id' => ['nullable', 'integer'], 'parent_id' => ['nullable', 'integer']];
    }

    protected function process(array $valid, array $params): array
    {
        return $this->ok(ProbeNotesModel::query()->create($valid + ['created_by_id' => $this->user()]), 'Created', 201);
    }
}
