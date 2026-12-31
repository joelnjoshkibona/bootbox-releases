<?php

namespace App\Modules\Kernel\Messages\NotificationActions\Services;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;

class NotificationActionsViewService
{
    // 'mappings' is a hand-named relation (see NotificationActionsModel,
    // model_hand_maintained: true) that a schema-only regenerate cannot
    // infer — required by the frontend Overview/Placeholders tabs.
    protected static array $eagerLoadRelationships = ['creator', 'updater', 'mappings'];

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
                : NotificationActionsModel::withTrashed()->where(['uuid' => $validParams['uuid']])->first();
            // This module returns 422 (not 404) for "not found" on view/edit —
            // a deliberate, tested convention specific to this module (see
            // test_view_returns_error_for_unknown_uuid), not the newer
            // generator's default abort(404) pattern.
            if (! $model) {
                throw new ApplicationException(__('Notification action not found.'));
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

    public function afterFetch(array $validParams, NotificationActionsModel $model): array
    {
        $model->load(self::$eagerLoadRelationships);
        $data = $model->toArray();

        return $data;
    }

    public function process(array $validParams, NotificationActionsModel $model): array
    {
        $data = $this->afterFetch($validParams, $model);

        return Helpers::success($data, 'Record fetched successfully');
    }
}
