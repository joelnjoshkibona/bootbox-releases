<?php

namespace App\Modules\Core\Approvals\RequestTypes\Services;

use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class RequestTypesDeleteService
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
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);
            $baseQuery = $query ?? RequestTypesModel::query();
            // Record scope seam: an app whose BaseModel defines applyRecordScope() narrows this
            // fetch to the rows the acting user may reach, so an out-of-scope uuid is "not found"
            // below exactly like a missing one. No-op in an app without that method.
            if (method_exists(RequestTypesModel::class, 'applyRecordScope')) {
                $baseQuery = RequestTypesModel::applyRecordScope($baseQuery);
            }
            $model = $baseQuery->where(['uuid' => $validParams['uuid']])->first();
            if (! $model) {
                $notFoundCode = method_exists(RequestTypesModel::class, 'isLocationBearing') && RequestTypesModel::isLocationBearing() ? 422 : 404;
                abort($notFoundCode, __('Record not found'));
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
                'uuid' => ['required', 'string', 'exists_in_org:request_types,uuid'],
            ], [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in request_types.',
            ]
        )->validate();
    }

    public function process(array $data, array $validParams, RequestTypesModel $model): array
    {
        $data = $this->beforeDelete($data, $validParams, $model);
        if (! $model) {
            throw new \Exception('RequestTypes not found.');
        }

        $model->delete();
        // Cascade delete request_type_steps -- inline_items children have no independent lifecycle.
        RequestTypeStepsModel::where('request_type_id', $model->id)->delete();
        $data = $this->afterDelete($data, $validParams, $model);

        return Helpers::success($data, 'Record deleted successfully');
    }

    public function beforeDelete($data, array $validParams, RequestTypesModel $model)
    {
        // Before Delete

        return $data;
    }

    public function afterDelete($data, array $validParams, RequestTypesModel $model)
    {
        // After Delete

        return $data;
    }
}
