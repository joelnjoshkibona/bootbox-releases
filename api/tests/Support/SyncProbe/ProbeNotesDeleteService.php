<?php

namespace Tests\Support\SyncProbe;

use App\Platform\Services\BaseService;

class ProbeNotesDeleteService extends BaseService
{
    protected function process(array $valid, array $params): array
    {
        ProbeNotesModel::query()->where('uuid', $params['uuid'])->firstOrFail()->delete();

        return $this->ok(null);
    }
}
