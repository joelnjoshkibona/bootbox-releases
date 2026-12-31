<?php

namespace App\Modules\Kernel\Places\Locations\Services;

use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Platform\Modules\References;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class LocationsDeleteCheckService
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

            $baseQuery = $query ?? LocationsModel::query();
            // Record scope seam: an app whose BaseModel defines applyRecordScope() narrows this
            // fetch to the rows the acting user may reach, so an out-of-scope uuid is "not found"
            // below exactly like a missing one. No-op in an app without that method.
            if (method_exists(LocationsModel::class, 'applyRecordScope')) {
                $baseQuery = LocationsModel::applyRecordScope($baseQuery);
            }
            $record = $baseQuery->where('uuid', $params['uuid'])->first();

            if (! $record) {
                throw new ApplicationException(__('Record not found'));
            }

            $relationships = $this->getActiveRelationships($record);
            $canDelete = collect($relationships)->every(fn ($r) => ($r['blocking'] ?? true) === false);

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

    protected function getActiveRelationships(LocationsModel $record): array
    {
        $relationships = [];

        // Self-referential FK (Locations.parent_id -> Locations.id) — not
        // auto-detected by the cross-module FK scan below, since it's the
        // same table checking itself. Hand-edited: re-apply after any
        // --only=DeleteCheckService regenerate, which does not know this.
        $childCount = $record->children()->count();
        if ($childCount > 0) {
            $relationships[] = [
                'name' => 'child_locations',
                'count' => $childCount,
                'label' => 'Child Locations',
                'icon' => 'GitFork',
                'blocking' => true,
                'message' => __($childCount > 1 ? ':count locations under it. Delete or move them first.' : ':count location under it. Delete or move them first.', ['count' => $childCount]),
            ];
        }

        $userLocationsCount = UserLocationsModel::where('location_id', $record->id)->count();
        if ($userLocationsCount > 0) {
            $relationships[] = [
                'name' => 'user_locations',
                'count' => $userLocationsCount,
                'label' => 'Assigned Users',
                'icon' => 'Users',
                'blocking' => false,
                'message' => __($userLocationsCount > 1 ? ':count users assigned here (assignments are removed).' : ':count user assigned here (assignments are removed).', ['count' => $userLocationsCount]),
            ];
        }

        // Both nullable FKs (a null location_id means "all locations"/unscoped),
        // so these are real but softer dependents than the two above.
        $notificationsCount = NotificationsModel::where('location_id', $record->id)->count();
        if ($notificationsCount > 0) {
            $relationships[] = [
                'name' => 'notifications',
                'count' => $notificationsCount,
                'label' => 'Notifications',
                'message' => __(':count notification(s) reference this location.', ['count' => $notificationsCount]),
            ];
        }

        $subscriptionsCount = NotificationSubscriptionsModel::where('location_id', $record->id)->count();
        if ($subscriptionsCount > 0) {
            $relationships[] = [
                'name' => 'notification_subscriptions',
                'count' => $subscriptionsCount,
                'label' => 'Notification Subscriptions',
                'message' => __(':count notification subscription(s) reference this location.', ['count' => $subscriptionsCount]),
            ];
        }

        // the records other modules keep at a location (their module.json "refers_to"), each its own reason
        foreach (References::counts('Locations', $record->id) as ['module' => $label, 'table' => $name, 'count' => $count]) {
            $relationships[] = [
                'name' => $name,
                'count' => $count,
                'label' => $label,
                'message' => __(':count :module record(s) reference this location.', ['count' => $count, 'module' => $label]),
            ];
        }

        return $relationships;
    }
}
