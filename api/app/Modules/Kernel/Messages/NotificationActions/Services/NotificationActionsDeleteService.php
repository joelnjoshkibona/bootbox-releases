<?php

namespace App\Modules\Kernel\Messages\NotificationActions\Services;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class NotificationActionsDeleteService
{
    /**
     * @param  array  $data  Request data
     * @param  array  $params  Route params (uuid)
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a
     *                               delegation service forcing a parent-record filter). Defaults to
     *                               a fresh, unscoped query when omitted.
     */
    public function execute(array $data, array $params, ?Builder $query = null)
    {
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);
            $model = ($query ?? NotificationActionsModel::query())->where(['uuid' => $validParams['uuid']])->first();
            if (! $model) {
                abort(404, 'Record not found');
            }
            $result = $this->process($data, $validParams, $model);
            DB::commit();

            return $result;
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    protected function validateParams(array $params): array
    {
        return validator(
            $params,
            [
                'uuid' => ['required', 'string', 'exists:notification_actions,uuid'],
            ], [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in notification_actions.',
            ]
        )->validate();
    }

    public function process(array $data, array $validParams, NotificationActionsModel $model): array
    {
        $data = $this->beforeDelete($data, $validParams, $model);
        if (! $model) {
            throw new \Exception('NotificationActions not found.');
        }

        $model->delete();

        $data = $this->afterDelete($data, $validParams, $model);

        return Helpers::success($data, 'Record deleted successfully');
    }

    public function beforeDelete($data, array $validParams, NotificationActionsModel $model)
    {
        // Prevent deletion if notification log records reference this action.
        $notificationCount = NotificationsModel::where('notification_action_id', $model->id)->count();
        if ($notificationCount > 0) {
            throw new ApplicationException(
                "Cannot delete notification action. {$notificationCount} notification log record(s) reference this action."
            );
        }

        // notification_mappings.notification_action_id has NO FK CASCADE
        // constraint (plain unsignedBigInteger + index — see the
        // NotificationMappings migration), so mappings do NOT auto-delete
        // when their action is removed. They must be removed first.
        $mappingCount = $model->mappings()->count();
        if ($mappingCount > 0) {
            throw new ApplicationException(
                "Cannot delete notification action. {$mappingCount} active channel mapping(s) are configured. Remove them first."
            );
        }

        return $data;
    }

    public function afterDelete($data, array $validParams, NotificationActionsModel $model)
    {
        // After Delete

        return $data;
    }
}
