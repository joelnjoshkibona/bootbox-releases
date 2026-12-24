<?php

namespace App\Modules\Custom\Work\Products\Services;

use App\Modules\Custom\Work\Products\ProductsModel;
use App\Platform\Services\BaseService;

class ProductsViewService extends BaseService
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
        ];
        $record = ($params['query'] ?? ProductsModel::applyRecordScope(ProductsModel::query()))->with($with)->where('uuid', $params['uuid'])->firstOrFail();

        return $this->ok($record, 'Record fetched successfully');
    }
}
