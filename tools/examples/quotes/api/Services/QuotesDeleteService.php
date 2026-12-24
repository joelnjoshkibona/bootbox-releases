<?php

namespace App\Modules\Custom\Work\Quotes\Services;

use App\Modules\Custom\Work\Quotes\QuotesModel;
use App\Platform\Services\BaseService;

/** Soft delete: the record goes to Trash, where it can be restored. */
class QuotesDeleteService extends BaseService
{
    protected function process(array $valid, array $params): array
    {
        $record = ($params['query'] ?? QuotesModel::applyRecordScope(QuotesModel::query()))->where('uuid', $params['uuid'])->firstOrFail();
        $this->refuseLockedDelete($record); // not in a locked status (approved, paid)
        $record->delete();

        return $this->ok(null, 'Record deleted successfully');
    }
}
