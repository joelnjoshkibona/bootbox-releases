<?php

namespace App\Modules\Kernel\Access\Roles\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class RolesDeleteService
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
            $model = ($query ?? RolesModel::query())->where(['uuid' => $validParams['uuid']])->first();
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
                'uuid' => ['required', 'string', 'exists_in_org:roles,uuid'],
            ], [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in roles.',
            ]
        )->validate();
    }

    public function process(array $data, array $validParams, RolesModel $model): array
    {
        $data = $this->beforeDelete($data, $validParams, $model);
        if (! $model) {
            throw new \Exception('Roles not found.');
        }

        // Clear the permissions JSON array on the role before soft-deleting it.
        $model->update(['permissions' => []]);

        $model->delete();

        $data = $this->afterDelete($data, $validParams, $model);

        return Helpers::success($data, 'Record deleted successfully');
    }

    public function beforeDelete($data, array $validParams, RolesModel $model)
    {
        // Block deletion while any user is directly assigned to this role
        // via their primary user_locations.role_id (RolesModel::users(), a
        // hasManyThrough) — matches the "users" relationship guard reported
        // by app(RolesDeleteCheckService::class)->getActiveRelationships().
        if ($model->isMain()) {
            throw new ApplicationException('Main roles cannot be deleted.');
        }
        $userCount = $model->users()->count();
        if ($userCount > 0) {
            throw new ApplicationException(
                "Cannot delete role. {$userCount} user(s) are assigned to this role. ".
                'Remove users from this role first.'
            );
        }
        $insights = RolesInsights::make();
        $holders = $insights->holdersCount($model);
        if ($holders > 0) {
            throw new ApplicationException('Cannot delete role. '.$insights->heldMessage($model));
        }

        return $data;
    }

    public function afterDelete($data, array $validParams, RolesModel $model)
    {
        // After Delete

        return $data;
    }
}
