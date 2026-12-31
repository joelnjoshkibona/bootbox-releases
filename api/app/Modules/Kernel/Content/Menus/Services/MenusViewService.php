<?php

namespace App\Modules\Kernel\Content\Menus\Services;

use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;

class MenusViewService
{
    protected static array $eagerLoadRelationships = ['creator', 'updater', 'parent'];

    public function execute(array $params)
    {
        try {
            $validParams = $this->validateParams($params);
            $model = MenusModel::withTrashed()->where(['uuid' => $validParams['uuid']])->first();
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
            ['uuid' => ['required', 'string']],
            [
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.required' => 'The Uuid is required.',
            ]
        )->validate();
    }

    public function afterFetch(array $validParams, MenusModel $model): array
    {
        $model->load(self::$eagerLoadRelationships);

        return $model->toArray();
    }

    public function process(array $validParams, MenusModel $model): array
    {
        $data = $this->afterFetch($validParams, $model);

        return Helpers::success($data, 'Record fetched successfully');
    }
}
