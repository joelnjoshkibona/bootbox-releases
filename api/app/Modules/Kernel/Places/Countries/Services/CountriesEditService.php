<?php

namespace App\Modules\Kernel\Places\Countries\Services;

use App\Modules\Kernel\Places\Countries\CountriesModel;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class CountriesEditService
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
            $model = ($query ?? CountriesModel::query())->where(['uuid' => $validParams['uuid']])->first();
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
            ['iso' => ['required', 'string', 'max:255', "unique:countries,iso,{$model->id}"],
                'name' => ['required', 'string', 'max:255', "unique:countries,name,{$model->id}"],
                'nicename' => ['nullable', 'string', 'max:255'],
                'iso3' => ['nullable', 'string', 'max:255'],
                'numcode' => ['nullable', 'string', 'max:255'],
                'phonecode' => ['nullable', 'string', 'max:255']],
            []
        )->validate();
    }

    protected function validateParams(array $params): array
    {
        return validator(
            $params,
            [
                'uuid' => ['required', 'string', 'exists:countries,uuid'],
            ], [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in countries.',
            ]
        )->validate();
    }

    public function process(array $validData, array $validParams, CountriesModel $model, array $inlineData = []): array
    {
        if (! $model) {
            throw new \Exception('Countries not found.');
        }
        $data = $this->beforeUpdate($validData, $validParams, $model);
        $model->update($data);

        $data = $this->afterUpdate($data, $validParams, $model->fresh());

        return Helpers::success($data, 'Record updated successfully');
    }

    public function beforeUpdate($validData, array $validParams, CountriesModel $model)
    {
        // Before Update
        $validData['updated_by_id'] = Auth::id();

        // No custom field processing
        return $validData;
    }

    public function afterUpdate($data, array $validParams, CountriesModel $model): CountriesModel
    {
        // After Update
        // No custom field processing
        return $model;
    }
}
