<?php

namespace App\Modules\Kernel\Users\UserLocations\Services;

use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class UserLocationsDeleteCheckService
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

            $baseQuery = ($query ?? UserLocationsModel::query())->with('location');
            // Record scope seam: an app whose BaseModel defines applyRecordScope() narrows this
            // fetch to the rows the acting user may reach, so an out-of-scope uuid is "not found"
            // below exactly like a missing one. No-op in an app without that method.
            if (method_exists(UserLocationsModel::class, 'applyRecordScope')) {
                $baseQuery = UserLocationsModel::applyRecordScope($baseQuery);
            }
            $record = $baseQuery->where('uuid', $params['uuid'])->first();

            if (! $record) {
                throw new ApplicationException(__('Record not found'));
            }

            $relationships = $this->getActiveRelationships($record);
            $canDelete = empty($relationships);

            // This pivot-style row has no display name of its own -- DeleteRecordModal.vue
            // (the generic frontend confirm dialog every module's delete check feeds) needs
            // a `nameField` to show "Delete ___?"; the assigned location's name is the only
            // sensible one, hence the eager-load above and this synthetic field.
            $recordData = $record->toArray();
            $recordData['location_name'] = $record->location?->name;

            return Helpers::success([
                'record' => $recordData,
                'relationships' => $relationships,
                'can_delete' => $canDelete,
            ], 'Delete check completed');
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 404, $e->getData());
        } catch (\Exception $e) {
            return Helpers::error($e->getMessage(), 500);
        }
    }

    protected function getActiveRelationships(UserLocationsModel $record): array
    {
        $relationships = [];

        // A user's primary location and their only location are each
        // independently blocking: either can fire alone (a primary location
        // with siblings still present; a lone non-primary location), or
        // both at once (the user's last remaining location, which is also
        // primary). Enforced, not advisory: the base controller runs this
        // check before every delete (App\Http\Controllers\Controller).
        if ($record->is_primary) {
            $relationships[] = [
                'name' => 'primary_location',
                'count' => 1,
                'label' => 'Primary Location',
                'message' => __("This is the user's primary location. Set another location as primary before deleting this one."),
            ];
        }

        $siblingCount = UserLocationsModel::where('user_id', $record->user_id)
            ->where('id', '!=', $record->id)
            ->count();
        if ($siblingCount === 0) {
            $relationships[] = [
                'name' => 'only_location',
                'count' => 1,
                'label' => 'Only Location',
                'message' => __("This is the user's only location. A user must have at least one location."),
            ];
        }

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

    protected function getCreatedRecordsCount(UserLocationsModel $record): int
    {
        // Count dependent records referencing this record across FK-linked tables.
        $count = 0;

        // No dependent tables detected — safe to delete without checks.
        return $count;
    }

    protected function getUpdatedRecordsCount(UserLocationsModel $record): int
    {
        // Count records this entry has last-updated across related tables.
        // Example: return SomeOtherModel::where('updated_by_id', $record->id)->count();
        return 0;
    }
}
