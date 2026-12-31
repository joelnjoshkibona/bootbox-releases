<?php

namespace App\Modules\Kernel\Messages\NotificationActions\Services;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class NotificationActionsDeleteCheckService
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

            $record = ($query ?? NotificationActionsModel::query())->where('uuid', $params['uuid'])->first();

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
            // Normalized to 422 for consistency with every other service in
            // this module (Create/View/Edit all use 422 for ApplicationException).
            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            return Helpers::error($e->getMessage(), 500);
        }
    }

    protected function getActiveRelationships(NotificationActionsModel $record): array
    {
        $relationships = [];

        // NOTE: deliberately does NOT check $record->placeholders() — no such
        // relation exists anywhere on NotificationActionsModel. The old
        // "placeholders" concept belonged to the pre-Mailables, DB-driven
        // Templates system, which was fully removed and replaced by plain
        // Mailables + Blade views (see project memory:
        // project_templates_removed_mailables.md). Calling it would throw
        // BadMethodCallException the instant this service is ever exercised.

        $mappingCount = $record->mappings()->count();
        if ($mappingCount > 0) {
            $relationships[] = [
                'name' => 'mappings',
                'count' => $mappingCount,
                'label' => 'Channel Mappings',
                'message' => __('messages.has_channel_mappings', ['count' => $mappingCount]),
            ];
        }

        $notificationCount = NotificationsModel::where(
            'notification_action_id', $record->id
        )->count();
        if ($notificationCount > 0) {
            $relationships[] = [
                'name' => 'notifications',
                'count' => $notificationCount,
                'label' => 'Dispatch Log Records',
                'message' => __(':count notification log record(s) reference this action.', ['count' => $notificationCount]),
            ];
        }

        return $relationships;
    }
}
