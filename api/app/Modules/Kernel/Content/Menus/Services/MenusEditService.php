<?php

namespace App\Modules\Kernel\Content\Menus\Services;

use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MenusEditService
{
    public function execute(array $data, array $params)
    {
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);
            $model = MenusModel::query()->where(['uuid' => $validParams['uuid']])->first();
            if (! $model) {
                abort(404, __('Record not found'));
            }

            $validData = $this->validateData($data, $model);
            $result = $this->process($validData, $validParams, $model);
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

    protected function validateData(array $data, MenusModel $model): array
    {
        return MenusRules::validate($data, $model);
    }

    protected function validateParams(array $params): array
    {
        return validator(
            $params,
            ['uuid' => ['required', 'string', 'exists:menus,uuid']],
            [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in menus.',
            ]
        )->validate();
    }

    public function process(array $validData, array $validParams, MenusModel $model): array
    {
        $data = $this->beforeUpdate($validData, $validParams, $model);
        $model->update($data);
        $data = $this->afterUpdate($data, $validParams, $model->fresh());

        return Helpers::success($data, 'Record updated successfully');
    }

    public function beforeUpdate(array $validData, array $validParams, MenusModel $model): array
    {
        $validData['updated_by_id'] = Auth::id();

        return $validData;
    }

    public function afterUpdate(array $data, array $validParams, MenusModel $model): MenusModel
    {
        return $model;
    }
}
