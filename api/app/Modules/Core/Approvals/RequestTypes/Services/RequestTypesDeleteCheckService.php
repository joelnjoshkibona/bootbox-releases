<?php

namespace App\Modules\Core\Approvals\RequestTypes\Services;

use App\Modules\Core\Approvals\ApprovalDelegations\ApprovalDelegationsModel;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class RequestTypesDeleteCheckService
{
    /**
     * @param  array  $params  Route params (uuid)
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a
     *                               delegation service forcing a parent-record filter). Defaults to
     *                               a fresh, unscoped query when omitted.
     */
    public function execute(array $params, ?Builder $query = null): array
    {
        try {
            if (empty($params['uuid'])) {
                throw new ApplicationException(__('UUID is required'));
            }

            $baseQuery = $query ?? RequestTypesModel::query();
            // Record scope seam: an app whose BaseModel defines applyRecordScope() narrows this
            // fetch to the rows the acting user may reach, so an out-of-scope uuid is "not found"
            // below exactly like a missing one. No-op in an app without that method.
            if (method_exists(RequestTypesModel::class, 'applyRecordScope')) {
                $baseQuery = RequestTypesModel::applyRecordScope($baseQuery);
            }
            $record = $baseQuery->where('uuid', $params['uuid'])->first();

            if (! $record) {
                throw new ApplicationException(__('Record not found'));
            }

            $relationships = $this->getActiveRelationships($record);
            $canDelete = empty($relationships);

            return Helpers::success([
                'record' => $record->toArray(),
                'relationships' => $relationships,
                'can_delete' => $canDelete,
            ], 'Delete check completed');
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 404, $e->getData());
        } catch (\Exception $e) {
            return Helpers::error($e->getMessage(), 500);
        }
    }

    protected function getActiveRelationships(RequestTypesModel $record): array
    {
        $relationships = [];

        // Check if this record was used as a creator/updater on related tables.
        // Add checks for any direct relationships defined in your schema.
        // Example:
        // $relatedCount = $record->relatedItems()->count();
        // if ($relatedCount > 0) {
        //     $relationships[] = [
        //         'name' => 'related_items',
        //         'count' => $relatedCount,
        //         'label' => 'Related Items',
        //         'message' => 'This record cannot be deleted because it has related items.',
        //     ];
        // }

        $createdCount = $this->getCreatedRecordsCount($record);
        if ($createdCount > 0) {
            $relationships[] = [
                'name' => 'created_records',
                'count' => $createdCount,
                'label' => 'Created Records',
                'message' => __('This record has created other records in the system.'),
            ];
        }

        return $relationships;
    }

    protected function getCreatedRecordsCount(RequestTypesModel $record): int
    {
        // Count dependent records referencing this record across FK-linked tables.
        $count = 0;
        // Its steps go with it (RequestTypesDeleteService); delegations that name it and its requests keep it.
        $count += ApprovalDelegationsModel::whereHas('requestTypes', fn ($q) => $q->where('request_types.id', $record->id))->count();
        $count += RequestsModel::where('request_type_id', $record->id)->count();

        return $count;
    }

    protected function getUpdatedRecordsCount(RequestTypesModel $record): int
    {
        // Count records this entry has last-updated across related tables.
        // Example: return SomeOtherModel::where('updated_by_id', $record->id)->count();
        return 0;
    }
}
