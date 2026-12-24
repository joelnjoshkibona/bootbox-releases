<?php

namespace Tests\Support\SyncProbe;

use App\Platform\Services\BaseService;

class NotesEditService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return ['name' => ['sometimes', 'required', 'string', 'max:50']];
    }

    protected function process(array $valid, array $params): array
    {
        $note = NotesModel::query()->where('uuid', $params['uuid'])->firstOrFail();
        unset($valid['uuid']);
        $note->update($valid);

        return $this->ok($note->fresh());
    }
}
