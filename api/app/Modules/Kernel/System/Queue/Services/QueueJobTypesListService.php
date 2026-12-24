<?php

namespace App\Modules\Kernel\System\Queue\Services;

use App\Modules\Kernel\System\Queue\QueueJobTypesModel;
use App\Platform\Support\Helpers;

class QueueJobTypesListService
{
    public function execute(array $data = []): array
    {
        $query = QueueJobTypesModel::query()->orderBy('module')->orderBy('label');

        if (! empty($data['module'])) {
            $query->where('module', $data['module']);
        }

        if (isset($data['is_active'])) {
            $query->where('is_active', (bool) $data['is_active']);
        }

        if (isset($data['is_dispatchable'])) {
            $query->where('is_dispatchable', (bool) $data['is_dispatchable']);
        }

        $types = $query->get();

        return Helpers::success([
            'data' => $types->toArray(),
        ], 'Job types fetched successfully');
    }
}
