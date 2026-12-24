<?php

namespace App\Modules\Kernel\Places\Locations\Services;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class LocationsDeleteService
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
        if (($held = ActionGate::holdsDelete($this, $params, $query)) !== null) {
            return $held; // it waits for approval
        }
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);
            $model = ($query ?? LocationsModel::query())->where(['uuid' => $validParams['uuid']])->first();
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
                'uuid' => ['required', 'string', 'exists_in_org:locations,uuid'],
            ], [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in locations.',
            ]
        )->validate();
    }

    public function process(array $data, array $validParams, LocationsModel $model): array
    {
        $data = $this->beforeDelete($data, $validParams, $model);
        if (! $model) {
            throw new \Exception('Locations not found.');
        }

        // Users assigned here only warn in the delete check: their assignments go with the location.
        UserLocationsModel::where('location_id', $model->id)->get()->each->delete();
        app(EffectivePermissionService::class)->bump();
        $model->delete();

        $data = $this->afterDelete($data, $validParams, $model);

        return Helpers::success($data, 'Record deleted successfully');
    }

    public function beforeDelete($data, array $validParams, LocationsModel $model)
    {
        // Hard enforcement, mirroring app(LocationsDeleteCheckService::class)->getActiveRelationships()'s
        // preview — that endpoint is read-only/informational, this is what
        // actually blocks the delete at commit time. Keep both in sync.
        if ($model->parent_id === null) {
            throw new ApplicationException('The organization itself cannot be deleted here.', ['field' => 'parent_id', 'code' => 'IS_ROOT']);
        }

        if ($model->children()->count() > 0) {
            throw new ApplicationException(
                'Cannot delete location. It has '.$model->children()->count().' child location(s). Please delete or move children first.',
                ['field' => 'children', 'code' => 'HAS_CHILDREN']
            );
        }

        if (NotificationsModel::where('location_id', $model->id)->exists()) {
            throw new ApplicationException(
                'Cannot delete location. It is referenced by notifications.',
                ['field' => 'notifications', 'code' => 'IN_USE']
            );
        }

        if (NotificationSubscriptionsModel::where('location_id', $model->id)->exists()) {
            throw new ApplicationException(
                'Cannot delete location. It is referenced by notification subscriptions.',
                ['field' => 'notification_subscriptions', 'code' => 'IN_USE']
            );
        }

        return $data;
    }

    public function afterDelete($data, array $validParams, LocationsModel $model)
    {
        // After Delete

        return $data;
    }
}
