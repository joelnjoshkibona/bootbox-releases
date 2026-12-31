<?php

namespace App\Modules\Kernel\Messages\NotificationMappings\Services;

use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class NotificationMappingsDeleteCheckService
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

            $record = ($query ?? NotificationMappingsModel::query())->where('uuid', $params['uuid'])->first();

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

    protected function getActiveRelationships(NotificationMappingsModel $record): array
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

    protected function getCreatedRecordsCount(NotificationMappingsModel $record): int
    {
        // Count dependent records referencing this record across FK-linked tables.
        $count = 0;

        // No dependent tables detected — safe to delete without checks.
        return $count;
    }

    protected function getUpdatedRecordsCount(NotificationMappingsModel $record): int
    {
        // Count records this entry has last-updated across related tables.
        // Example: return SomeOtherModel::where('updated_by_id', $record->id)->count();
        return 0;
    }
}
