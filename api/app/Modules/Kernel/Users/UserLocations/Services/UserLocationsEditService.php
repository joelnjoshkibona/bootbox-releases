<?php

namespace App\Modules\Kernel\Users\UserLocations\Services;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Auth\Permissions\PermissionNameRules;
use App\Modules\Kernel\Access\Roles\Rules\AssignableRole;
use App\Modules\Kernel\Access\Roles\Rules\CustomRoleId;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\Operations\ChangeMainRole;
use App\Modules\Kernel\Users\Users\Services\UsersInOrganization;
use App\Platform\Rules\AccessibleLocation;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UserLocationsEditService
{
    /**
     * @param  array  $data  Request data
     * @param  array  $params  Route params (uuid)
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a
     *                               delegation service forcing a parent-record filter). A uuid that
     *                               exists but doesn't match the scope naturally 404s here — no
     *                               separate ownership check needed. Defaults to a fresh, unscoped
     *                               query when omitted.
     */
    public function execute(array $data, array $params, ?Builder $query = null)
    {
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);
            $baseQuery = $query ?? UserLocationsModel::query();
            // Record scope seam: an app whose BaseModel defines applyRecordScope() narrows this
            // fetch to the rows the acting user may reach, so an out-of-scope uuid is "not found"
            // below exactly like a missing one. No-op in an app without that method.
            if (method_exists(UserLocationsModel::class, 'applyRecordScope')) {
                $baseQuery = UserLocationsModel::applyRecordScope($baseQuery);
            }
            $model = $baseQuery->where(['uuid' => $validParams['uuid']])->first();
            if (! $model) {
                $notFoundCode = method_exists(UserLocationsModel::class, 'isLocationBearing') && UserLocationsModel::isLocationBearing() ? 422 : 404;
                abort($notFoundCode, __('Record not found'));
            }
            $inlineData = [];

            $validData = $this->validateData($data, $model);
            $result = $this->process($validData, $validParams, $model, $inlineData);
            DB::commit();

            return $result;
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (UniqueConstraintViolationException $e) {
            DB::rollBack();

            return Helpers::error('This record conflicts with an existing one (duplicate value for a unique field or field combination).', 422);
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    protected function validateData(array $data, $model): array
    {
        return validator(
            $data,
            ['user_id' => ['required', 'integer', 'exists:users,id'],
                'location_id' => ['required', 'integer', 'exists_in_org:locations,id', ...(class_exists('App\Platform\Rules\AccessibleLocation') ? [new AccessibleLocation] : [])],
                'role_id' => ['required', 'integer', 'exists_in_org:roles,id', new AssignableRole],
                'is_primary' => ['required', 'boolean'],
                'roles' => ['nullable', 'array'],
                'roles.*' => ['integer', 'exists_in_org:roles,id', new CustomRoleId],
                ...PermissionNameRules::grantsAndDenies()],
            []
        )->after(fn ($validator) => PermissionNameRules::rejectGrantedAndDenied($validator, $data))->validate();
    }

    protected function validateParams(array $params): array
    {
        return validator(
            $params,
            [
                'uuid' => ['required', 'string', 'exists:user_locations,uuid'],
            ], [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in user_locations.',
            ]
        )->validate();
    }

    public function process(array $validData, array $validParams, UserLocationsModel $model, array $inlineData = []): array
    {
        if (! $model) {
            throw new \Exception('UserLocations not found.');
        }
        if ((int) $validData['user_id'] !== (int) $model->user_id && ! UsersInOrganization::actorIsPlatform()) {
            $why = __('This place belongs to another user. Add the user to the location instead.');
            throw new ApplicationException($why, ['user_id' => $why]);
        }
        if (! $validData['is_primary'] && $model->is_primary && ! UsersInOrganization::actorIsPlatform()) {
            $why = __('Choose another location as primary instead.'); // without a primary place they would have no main role
            throw new ApplicationException($why, ['is_primary' => $why]);
        }
        ChangeMainRole::refuseElsewhere((int) $validData['user_id'], $validData['role_id']);
        $data = $this->beforeUpdate($validData, $validParams, $model);
        $model->update($data);

        $data = $this->afterUpdate($data, $validParams, $model->fresh());

        return Helpers::success($data, 'Record updated successfully');
    }

    public function beforeUpdate($validData, array $validParams, UserLocationsModel $model)
    {
        // Before Update
        $validData['updated_by_id'] = Auth::id();

        // No custom field processing
        return $validData;
    }

    public function afterUpdate($data, array $validParams, UserLocationsModel $model): UserLocationsModel
    {
        // After Update
        // A user has at most one primary location per organization. Runs
        // inside execute()'s own transaction, so this and the update above
        // commit/roll back together.
        if ($model->is_primary) {
            UserLocationsModel::where('user_id', $model->user_id)
                ->whereIn('location_id', Organizations::locationIdsInOrganizationOf((int) $model->location_id))
                ->where('id', '!=', $model->id)
                ->update(['is_primary' => false]);
            app(EffectivePermissionService::class)->bump();
        }

        return $model;
    }
}
