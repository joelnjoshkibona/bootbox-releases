<?php

namespace App\Modules\Kernel\Content\Menus\Services;

use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\DB;

class MenusDeleteService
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
            ['uuid' => ['required', 'string', 'exists:menus,uuid']],
            [
                'uuid.required' => 'The Uuid field is required.',
                'uuid.string' => 'The Uuid must be a string.',
                'uuid.exists' => 'The selected Uuid is invalid or does not exist in menus.',
            ]
        )->validate();
    }

    public function process(array $data, array $validParams, MenusModel $model): array
    {
        $data = $this->beforeDelete($data, $validParams, $model);

        // Deleting a section deletes its children too -- an orphaned child
        // pointing at a soft-deleted parent has nowhere sensible to render.
        foreach ($model->children as $child) {
            $child->delete();
        }

        $model->delete();
        $data = $this->afterDelete($data, $validParams, $model);

        return Helpers::success($data, 'Record deleted successfully');
    }

    public function beforeDelete(array $data, array $validParams, MenusModel $model): array
    {
        return $data;
    }

    public function afterDelete(array $data, array $validParams, MenusModel $model): array
    {
        return $data;
    }
}
