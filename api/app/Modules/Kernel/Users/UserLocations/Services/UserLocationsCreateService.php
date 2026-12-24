<?php

namespace App\Modules\Kernel\Users\UserLocations\Services;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Auth\Permissions\PermissionNameRules;
use App\Modules\Kernel\Access\Roles\Rules\AssignableRole;
use App\Modules\Kernel\Access\Roles\Rules\CustomRoleId;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\Operations\ChangeMainRole;
use App\Platform\Rules\AccessibleLocation;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UserLocationsCreateService
{
    /**
     * @param  array  $data  Request data
     * @param  array  $params  Server-forced field overrides, merged into $validData
     *                         AFTER validateData() runs. Always wins over whatever the client sent
     *                         for the same key, and survives even when this class's own validation
     *                         rules don't declare that column at all (Laravel's validate() only
     *                         returns declared rule keys — a pre-validation merge alone can't
     *                         guarantee that). Used by delegation services to force a parent-scope
     *                         FK; empty for every other caller today.
     */
    public function execute(array $data, array $params = [])
    {
        DB::beginTransaction();
        try {
            $inlineData = [];

            $validData = $this->validateData($data);
            if (! empty($params)) {
                $validData = array_merge($validData, $params);
            }
            $result = $this->process($validData, $inlineData);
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

    protected function validateData(array $data): array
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

    public function process(array $validData, array $inlineData = []): array
    {
        ChangeMainRole::refuseElsewhere((int) $validData['user_id'], $validData['role_id']);
        $validData = $this->beforeCreate($validData);
        $model = UserLocationsModel::create($validData);

        $data = $this->afterCreate($validData, $model->fresh());

        return Helpers::success($data, 'Record created successfully', 201);
    }

    public function beforeCreate($validData)
    {
        // Before Create
        $validData['created_by_id'] = Auth::id();

        // No custom field processing
        return $validData;
    }

    public function afterCreate($validData, UserLocationsModel $model): UserLocationsModel
    {
        // After Create
        // A user has at most one primary location per organization. Runs
        // inside execute()'s own transaction, so this and the create above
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
