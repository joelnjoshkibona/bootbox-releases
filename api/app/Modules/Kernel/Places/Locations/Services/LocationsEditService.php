<?php

namespace App\Modules\Kernel\Places\Locations\Services;

use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Actions\ActionGate;
use App\Platform\Rules\AccessibleLocation;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LocationsEditService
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
            $model = ($query ?? LocationsModel::query())->where(['uuid' => $validParams['uuid']])->first();
            if (! $model) {
                abort(404, __('Record not found'));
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
        // Circular-reference guard, checked BEFORE the field validator: only
        // triggers when parent_id is actually changing. LocationsModel::
        // canBeParentOf() walks the location_closures table (rebuilt on every
        // create/reparent via LocationsModel::booted()) to detect whether the
        // candidate parent is already a descendant of $model — i.e. whether
        // accepting it would create a cycle in the hierarchy.
        if (isset($data['parent_id']) && $data['parent_id'] !== $model->parent_id) {
            $newParentId = $data['parent_id'];

            if ($newParentId === $model->id) {
                throw ValidationException::withMessages([
                    'parent_id' => [__('A location cannot be its own parent.')],
                ]);
            }

            if ($newParentId !== null) {
                $newParent = LocationsModel::find($newParentId);
                if (! $newParent) {
                    throw ValidationException::withMessages([
                        'parent_id' => [__('Selected parent location does not exist.')],
                    ]);
                }

                if (! $newParent->canBeParentOf($model->id)) {
                    throw ValidationException::withMessages([
                        'parent_id' => [__('Cannot set this location as parent. It would create a circular reference.')],
                    ]);
                }
            }
        }

        $isRoot = $model->parent_id === null;
        // the root is the organization; its type and status never change here, and it has no parent.
        $rules = ['name' => ['required', 'string', 'max:255', "unique_in_org:locations,name,{$model->id}"],
            'code' => ['required', 'string', 'max:255', "unique_in_org:locations,code,{$model->id}"],
            'location_type_id' => ['required', 'integer', 'exists_in_org:location_types,id'],
            // Moving a location is only into a parent the user reaches; keeping its parent is always allowed.
            'parent_id' => $isRoot ? ['prohibited'] : ['required', 'integer', 'exists_in_org:locations,id',
                (int) ($data['parent_id'] ?? 0) === (int) $model->parent_id ? 'present' : new AccessibleLocation],
            'status_id' => ['required', 'integer', 'exists:statuses,id'],
            ...LocationsFields::rules()];

        $validator = validator($data, $rules);
        if ($isRoot) {
            $validator->after(function ($v) use ($data, $model) {
                if (isset($data['location_type_id']) && (int) $data['location_type_id'] !== (int) $model->location_type_id) {
                    $v->errors()->add('location_type_id', 'The organization keeps its type.');
                }
                if (isset($data['status_id']) && (int) $data['status_id'] !== (int) $model->status_id) {
                    $v->errors()->add('status_id', 'The organization status is changed from its own settings.');
                }
            });
        }

        return $validator->validate();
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

    public function process(array $validData, array $validParams, LocationsModel $model, array $inlineData = []): array
    {
        if (! $model) {
            throw new \Exception('Locations not found.');
        }
        $data = $this->beforeUpdate($validData, $validParams, $model);
        $model->update($data);

        $data = $this->afterUpdate($data, $validParams, $model->fresh());

        return Helpers::success($data, 'Record updated successfully');
    }

    public function beforeUpdate($validData, array $validParams, LocationsModel $model)
    {
        // parent_id changes need no path/level recalculation here — the
        // location_closures table is rebuilt automatically via
        // LocationsModel::booted()'s updated() hook whenever parent_id is dirty.
        $validData['updated_by_id'] = Auth::id() ?? UsersModel::SYSTEM;
        $validData = LocationsFields::resolve($validData, $model);

        return $validData;
    }

    public function afterUpdate($data, array $validParams, LocationsModel $model): LocationsModel
    {
        $model->load(['locationType', 'status', 'parent', 'children', 'updater']);

        return $model;
    }
}
