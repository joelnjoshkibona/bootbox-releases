<?php

namespace App\Modules\Kernel\Messages\Notifications\Services;

use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class NotificationsDeleteService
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
            $model = ($query ?? NotificationsModel::query())->where(['uuid' => $validParams['uuid']])->first();
            if (! $model) {
                abort(404, __('Record not found'));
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
                'uuid' => ['required', 'string', 'exists:notifications,uuid'],
            ], [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in notifications.',
            ]
        )->validate();
    }

    public function process(array $data, array $validParams, NotificationsModel $model): array
    {
        // Delete is kept for inbox dismissal — service layer enforces ownership.
        // Notifications.deleteAny is a real, seeded permission checked only here
        // (not as a route middleware) for support/admin roles to delete on behalf
        // of a user.
        $isOwner = (int) $model->recipient_user_id === (int) Auth::id();
        $canDeleteAny = Gate::allows('permission', ['Notifications.deleteAny']);
        if (! $isOwner && ! $canDeleteAny) {
            return Helpers::error(__('messages.own_notifications_only'), 403);
        }

        $data = $this->beforeDelete($data, $validParams, $model);
        if (! $model) {
            throw new \Exception('Notifications not found.');
        }

        $model->delete();

        $data = $this->afterDelete($data, $validParams, $model);

        return Helpers::success($data, 'Record deleted successfully');
    }

    public function beforeDelete($data, array $validParams, NotificationsModel $model)
    {
        // Before Delete

        return $data;
    }

    public function afterDelete($data, array $validParams, NotificationsModel $model)
    {
        // After Delete

        return $data;
    }
}
