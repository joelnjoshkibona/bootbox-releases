<?php

namespace App\Modules\Custom\Work\Products\Services;

use App\Modules\Custom\Work\Products\ProductsModel;
use App\Platform\Services\BaseService;

/** Soft delete: the record goes to Trash, where it can be restored. */
class ProductsDeleteService extends BaseService
{
    protected function process(array $valid, array $params): array
    {
        $record = ($params['query'] ?? ProductsModel::applyRecordScope(ProductsModel::query()))->where('uuid', $params['uuid'])->firstOrFail();
        $this->refuseLockedDelete($record); // not in a locked status (approved, paid)
        $record->delete();

        return $this->ok(null, 'Record deleted successfully');
    }
}
