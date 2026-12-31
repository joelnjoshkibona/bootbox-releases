<?php

namespace App\Modules\Kernel\Messages\NotificationSubscriptions\Services;

use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class NotificationSubscriptionsDeleteCheckService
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

            $baseQuery = $query ?? NotificationSubscriptionsModel::query();
            // Record scope seam: an app whose BaseModel defines applyRecordScope() narrows this
            // fetch to the rows the acting user may reach, so an out-of-scope uuid is "not found"
            // below exactly like a missing one. No-op in an app without that method.
            if (method_exists(NotificationSubscriptionsModel::class, 'applyRecordScope')) {
                $baseQuery = NotificationSubscriptionsModel::applyRecordScope($baseQuery);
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

    protected function getActiveRelationships(NotificationSubscriptionsModel $record): array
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

    protected function getCreatedRecordsCount(NotificationSubscriptionsModel $record): int
    {
        // Count dependent records referencing this record across FK-linked tables.
        $count = 0;

        // No dependent tables detected — safe to delete without checks.
        return $count;
    }

    protected function getUpdatedRecordsCount(NotificationSubscriptionsModel $record): int
    {
        // Count records this entry has last-updated across related tables.
        // Example: return SomeOtherModel::where('updated_by_id', $record->id)->count();
        return 0;
    }
}
