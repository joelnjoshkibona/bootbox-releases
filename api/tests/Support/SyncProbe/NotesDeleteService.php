<?php

namespace Tests\Support\SyncProbe;

use App\Platform\Services\BaseService;

class NotesDeleteService extends BaseService
{
    protected function process(array $valid, array $params): array
    {
        NotesModel::query()->where('uuid', $params['uuid'])->firstOrFail()->delete();

        return $this->ok(null);
    }
}
