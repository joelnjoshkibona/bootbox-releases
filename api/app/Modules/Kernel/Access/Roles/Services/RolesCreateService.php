<?php

namespace App\Modules\Kernel\Access\Roles\Services;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Rules\PlatformOnlyPermission;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RolesCreateService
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
            if (($held = ActionGate::holdsSave($this, $validData, $params)) !== null) {
                DB::commit();

                return $held; // it waits for approval: nothing is saved
            }
            $result = $this->process($validData, $inlineData);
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

    protected function validateData(array $data): array
    {
        return validator(
            $data,
            ['name' => ['required', 'string', 'max:255', 'unique_in_org:roles,name'],
                'description' => ['nullable', 'string'],
                'role_type' => ['nullable', 'string', 'max:255'],
                'status_id' => ['nullable', 'integer', 'exists:statuses,id'],
                'start_from' => ['nullable', 'string', 'exists_in_org:roles,uuid'],
                'permissions' => ['nullable', 'array'],
                'permissions.*' => ['string', 'exists:permissions,name', new PlatformOnlyPermission]],
            []
        )->validate();
    }

    public function process(array $validData, array $inlineData = []): array
    {
        $validData = $this->beforeCreate($validData);
        $startFrom = Arr::pull($validData, 'start_from');
        if ($startFrom) {
            // "Start from" copies the permissions once; later changes to that role don't flow here.
            $validData['permissions'] = array_values((array) RolesModel::where('uuid', $startFrom)->value('permissions'));
        }
        $model = RolesModel::create($validData);
        if ($startFrom) {
            return Helpers::success($model->fresh(), 'Record created successfully', 201);
        }

        $data = $this->afterCreate($validData, $model->fresh());

        return Helpers::success($data, 'Record created successfully', 201);
    }

    public function beforeCreate($validData)
    {
        // Before Create
        $validData['created_by_id'] = Auth::id();
        // only custom roles are created; the four main roles are seeded.
        $validData['role_type'] = 'custom';
        $validData['status_id'] ??= StatusesModel::ACTIVE;

        // No custom field processing
        return $validData;
    }

    public function afterCreate($validData, RolesModel $model): RolesModel
    {
        // A new role starts with the baseline Dashboard-module permission names, unioned with
        // whatever the client submitted. The defaults are only a starting point on create: later
        // full-set saves (RolesManagePermissionsService) store exactly what is submitted.
        $submitted = $validData['permissions'] ?? [];
        $final = array_values(array_unique(array_merge($submitted, $this->getDefaultPermissionNames())));
        if (! empty($final)) {
            $model->update(['permissions' => $final]);
        }

        return $model;
    }

    /**
     * The baseline permission names a new role starts with: every permission of the "Dashboard"
     * module. Applied on create only.
     *
     * @return string[]
     */
    public function getDefaultPermissionNames(): array
    {
        return PermissionsModel::where('module', 'Dashboard')->pluck('name')->toArray();
    }
}
