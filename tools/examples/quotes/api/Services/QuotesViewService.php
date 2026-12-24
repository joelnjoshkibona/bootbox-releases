<?php

namespace App\Modules\Custom\Work\Quotes\Services;

use App\Modules\Custom\Work\Quotes\QuotesModel;
use App\Platform\Services\BaseService;

class QuotesViewService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return [];
    }

    protected function process(array $valid, array $params): array
    {
        $with = [
            'creator:id,uuid,name',
            'updater:id,uuid,name',
            'lines.item:id,uuid,name',
        ];
        $record = ($params['query'] ?? QuotesModel::applyRecordScope(QuotesModel::query()))->with($with)->where('uuid', $params['uuid'])->firstOrFail();

        return $this->ok($record, 'Record fetched successfully');
    }
}
