<?php

namespace App\Modules\Kernel\Access\Permissions\Services;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PermissionsEditService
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
            $model = ($query ?? PermissionsModel::query())->where(['uuid' => $validParams['uuid']])->first();
            if (! $model) {
                abort(404, __('Record not found'));
            }
            $inlineData = [];

            $validData = $this->validateData($data, $model);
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
        return validator(
            $data,
            ['name' => ['required', 'string', 'max:255', "unique:permissions,name,{$model->id}"],
                'title' => ['required', 'string', 'max:255'],
                'module' => ['required', 'string', 'max:255'],
                'description' => ['nullable', 'string']],
            []
        )->validate();
    }

    protected function validateParams(array $params): array
    {
        return validator(
            $params,
            [
                'uuid' => ['required', 'string', 'exists:permissions,uuid'],
            ], [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in permissions.',
            ]
        )->validate();
    }

    public function process(array $validData, array $validParams, PermissionsModel $model, array $inlineData = []): array
    {
        if (! $model) {
            throw new \Exception('Permissions not found.');
        }
        $data = $this->beforeUpdate($validData, $validParams, $model);
        $oldName = $model->name;
        $model->update($data);

        // roles and assignments store permission names, so a rename rewrites them in the same transaction.
        if ($oldName !== $model->name) {
            $this->renameInStoredPermissions($oldName, $model->name);
        }

        $data = $this->afterUpdate($data, $validParams, $model->fresh());

        return Helpers::success($data, 'Record updated successfully');
    }

    /** Rewrites $old to $new inside roles.permissions and user_locations.granted/denied_permissions, in every organization. */
    public function renameInStoredPermissions(string $old, string $new): void
    {
        $columns = ['roles' => ['permissions'], 'user_locations' => ['granted_permissions', 'denied_permissions']];

        foreach ($columns as $table => $names) {
            foreach ($names as $column) {
                DB::table($table)->whereNotNull($column)->orderBy('id')->each(function ($row) use ($table, $column, $old, $new) {
                    $list = json_decode($row->{$column}, true);
                    if (! is_array($list) || ! in_array($old, $list, true)) {
                        return;
                    }
                    $renamed = array_values(array_unique(array_map(fn ($name) => $name === $old ? $new : $name, $list)));
                    DB::table($table)->where('id', $row->id)->update([$column => json_encode($renamed)]);
                });
            }
        }

        app(EffectivePermissionService::class)->bump();
    }

    public function beforeUpdate($validData, array $validParams, PermissionsModel $model)
    {
        // Before Update
        $validData['updated_by_id'] = Auth::id();

        // No custom field processing
        return $validData;
    }

    public function afterUpdate($data, array $validParams, PermissionsModel $model): PermissionsModel
    {
        // After Update
        // No custom field processing
        return $model;
    }
}
