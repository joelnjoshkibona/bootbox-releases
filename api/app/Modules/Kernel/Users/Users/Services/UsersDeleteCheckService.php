<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class UsersDeleteCheckService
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

            $baseQuery = $query ?? UsersModel::query();
            // Record scope seam: an app whose BaseModel defines applyRecordScope() narrows this
            // fetch to the rows the acting user may reach, so an out-of-scope uuid is "not found"
            // below exactly like a missing one. No-op in an app without that method.
            if (method_exists(UsersModel::class, 'applyRecordScope')) {
                $baseQuery = UsersModel::applyRecordScope($baseQuery);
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

    protected function getActiveRelationships(UsersModel $record): array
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

    protected function getCreatedRecordsCount(UsersModel $record): int
    {
        // Count dependent records referencing this record across FK-linked tables.
        $count = 0;
        // Could not resolve module for table 'force_password_resets' — add it to the registry.
        // $count += \DB::table('force_password_resets')->where('user_id', $record->id)->count();
        // Could not resolve module for table 'otps' — add it to the registry.
        // $count += \DB::table('otps')->where('user_id', $record->id)->count();
        // Could not resolve module for table 'user_device_tokens' — add it to the registry.
        // $count += \DB::table('user_device_tokens')->where('user_id', $record->id)->count();
        // Could not resolve module for table 'user_invitations' — add it to the registry.
        // $count += \DB::table('user_invitations')->where('user_id', $record->id)->count();
        $count += UserLocationsModel::where('user_id', $record->id)->count();

        return $count;
    }
}
