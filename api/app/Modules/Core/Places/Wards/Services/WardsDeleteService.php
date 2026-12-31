<?php

namespace App\Modules\Core\Places\Wards\Services;

use App\Modules\Core\Places\Wards\WardsModel;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class WardsDeleteService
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
            $model = ($query ?? WardsModel::query())->where(['uuid' => $validParams['uuid']])->first();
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
                'uuid' => ['required', 'string', 'exists:wards,uuid'],
            ], [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in wards.',
            ]
        )->validate();
    }

    public function process(array $data, array $validParams, WardsModel $model): array
    {
        $data = $this->beforeDelete($data, $validParams, $model);
        if (! $model) {
            throw new \Exception('Wards not found.');
        }

        $model->delete();

        $data = $this->afterDelete($data, $validParams, $model);

        return Helpers::success($data, 'Record deleted successfully');
    }

    public function beforeDelete($data, array $validParams, WardsModel $model)
    {
        // Before Delete

        return $data;
    }

    public function afterDelete($data, array $validParams, WardsModel $model)
    {
        // After Delete

        return $data;
    }
}
