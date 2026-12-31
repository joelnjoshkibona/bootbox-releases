<?php

namespace App\Modules\Kernel\Access\Roles\Services;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class RolesEditService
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
            $model = ($query ?? RolesModel::query())->where(['uuid' => $validParams['uuid']])->first();
            if (! $model) {
                abort(404, __('Record not found'));
            }
            if ($model->isOwner()) {
                DB::rollBack();

                return Helpers::error('The Owner role is locked and cannot be edited.', 403);
            }
            $inlineData = [];

            $validData = $this->validateData($data, $model);
            if (($held = ActionGate::holdsSave($this, $validData, $validParams, $model)) !== null) {
                DB::commit();

                return $held; // it waits for approval: nothing is saved
            }
            $result = $this->process($validData, $validParams, $model, $inlineData);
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

    protected function validateData(array $data, $model): array
    {
        $validated = validator(
            $data,
            ['name' => ['required', 'string', 'max:255', "unique_in_org:roles,name,{$model->id}"],
                'description' => ['nullable', 'string'],
                'role_type' => ['nullable', 'string', 'max:255'],
                'status_id' => ['nullable', 'integer', 'exists:statuses,id'],
                'permissions' => ['nullable', 'array'],
                'permissions.*' => ['string', 'exists:permissions,name']],
            []
        )->validate();

        // the type never changes, permissions are saved through PUT /roles/{uuid}/permissions,
        // and a main role keeps its name (only its description is editable).
        unset($validated['role_type'], $validated['permissions']);
        if ($model->isMain() && $validated['name'] !== $model->name) {
            throw new ApplicationException(__('messages.validation_failed'), ['name' => [__('Main role names are fixed.')]]);
        }

        return $validated;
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

    public function process(array $validData, array $validParams, RolesModel $model, array $inlineData = []): array
    {
        if (! $model) {
            throw new \Exception('Roles not found.');
        }
        $data = $this->beforeUpdate($validData, $validParams, $model);
        // A shared main role is copied to this organization on its first edit; only its description changes.
        if ($model->isMain()) {
            $saved = MainRoles::saveAttributes($model, ['description' => $data['description'] ?? $model->description], $data['updated_by_id']);
            if ($saved->id !== $model->id) {
                app(EffectivePermissionService::class)->bump();
            }
            $model = $saved;
        } else {
            $model->update($data);
        }

        $data = $this->afterUpdate($data, $validParams, $model->fresh());

        return Helpers::success($data, 'Record updated successfully');
    }

    public function beforeUpdate($validData, array $validParams, RolesModel $model)
    {
        // Before Update
        $validData['updated_by_id'] = Auth::id();
        if (($validData['status_id'] ?? null) === null) {
            unset($validData['status_id']);
        }

        // No custom field processing
        return $validData;
    }

    public function afterUpdate($data, array $validParams, RolesModel $model): RolesModel
    {
        // After Update
        // No custom field processing
        return $model;
    }
}
