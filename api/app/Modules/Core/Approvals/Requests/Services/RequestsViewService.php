<?php

namespace App\Modules\Core\Approvals\Requests\Services;

use App\Modules\Core\Approvals\RequestItems\RequestItemsModel;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class RequestsViewService
{
    protected static array $eagerLoadRelationships = ['requestType', 'requester', 'location', 'creator', 'updater'];

    /**
     * @param  array  $params  Route params (uuid)
     * @param  Builder|null  $query  Base query, pre-scoped by a caller (e.g. a
     *                               delegation service forcing a parent-record filter). Defaults to
     *                               a fresh, unscoped query when omitted.
     */
    public function execute(array $params, ?Builder $query = null)
    {
        try {
            $validParams = $this->validateParams($params);
            $baseQuery = $query ?? RequestsModel::query()->withTrashed();
            // Record scope seam: an app whose BaseModel defines applyRecordScope() narrows this
            // fetch to the rows the acting user may reach, so an out-of-scope uuid is "not found"
            // below exactly like a missing one. No-op in an app without that method.
            if (method_exists(RequestsModel::class, 'applyRecordScope')) {
                $baseQuery = RequestsModel::applyRecordScope($baseQuery);
            }
            $model = $baseQuery->where(['uuid' => $validParams['uuid']])->first();
            if (! $model) {
                abort(404, __('Record not found'));
            }

            return $this->process($validParams, $model);
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            throw $e;
        }
    }

    protected function validateParams(array $params): array
    {
        return validator(
            $params,
            [
                'uuid' => ['required', 'string'],
            ], [
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.required' => 'The Uuid is required.',
            ]
        )->validate();
    }

    public function afterFetch(array $validParams, RequestsModel $model): array
    {
        $model->load(self::$eagerLoadRelationships);
        $data = $model->toArray();
        $data['request_items'] = RequestItemsModel::where('request_id', $model->id)->get()->toArray();

        return $data;
    }

    public function process(array $validParams, RequestsModel $model): array
    {
        $data = $this->afterFetch($validParams, $model);

        return Helpers::success($data, 'Record fetched successfully');
    }
}
