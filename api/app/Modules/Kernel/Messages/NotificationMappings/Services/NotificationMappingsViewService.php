<?php

namespace App\Modules\Kernel\Messages\NotificationMappings\Services;

use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class NotificationMappingsViewService
{
    protected static array $eagerLoadRelationships = ['action', 'creator', 'updater'];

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
            $model = $query !== null
                ? $query->where(['uuid' => $validParams['uuid']])->first()
                : NotificationMappingsModel::withTrashed()->where(['uuid' => $validParams['uuid']])->first();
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

    public function afterFetch(array $validParams, NotificationMappingsModel $model): array
    {
        $model->load(self::$eagerLoadRelationships);
        $data = $model->toArray();

        return $data;
    }

    public function process(array $validParams, NotificationMappingsModel $model): array
    {
        $data = $this->afterFetch($validParams, $model);

        return Helpers::success($data, 'Record fetched successfully');
    }
}
