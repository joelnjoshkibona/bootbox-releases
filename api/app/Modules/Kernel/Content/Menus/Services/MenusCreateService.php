<?php

namespace App\Modules\Kernel\Content\Menus\Services;

use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class MenusCreateService
{
    public function execute(array $data, array $params = [])
    {
        DB::beginTransaction();
        try {
            $validData = $this->validateData($data);
            if (! empty($params)) {
                $validData = array_merge($validData, $params);
            }
            $result = $this->process($validData);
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

    protected function validateData(array $data): array
    {
        return MenusRules::validate($data, null, true);
    }

    public function process(array $validData): array
    {
        $validData = $this->beforeCreate($validData);
        $model = MenusModel::create($validData);
        $data = $this->afterCreate($validData, $model->fresh());

        return Helpers::success($data, 'Record created successfully', 201);
    }

    public function beforeCreate(array $validData): array
    {
        $validData['created_by_id'] = Auth::id();

        if (! array_key_exists('position', $validData) || $validData['position'] === null) {
            $validData['position'] = (int) MenusModel::query()
                ->where('parent_id', $validData['parent_id'] ?? null)
                ->max('position') + 1;
        }

        return $validData;
    }

    public function afterCreate(array $validData, MenusModel $model): MenusModel
    {
        return $model;
    }
}
