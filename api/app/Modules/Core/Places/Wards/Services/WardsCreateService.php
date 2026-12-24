<?php

namespace App\Modules\Core\Places\Wards\Services;

use App\Modules\Core\Places\Wards\WardsModel;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class WardsCreateService
{
    /**
     * @param  array  $data  Request data
     * @param  array  $params  Server-forced field overrides, merged into $validData
     *                         AFTER validateData() runs. Always wins over whatever the client sent
     *                         for the same key, and survives even when this class's own validation
     *                         rules don't declare that column at all (Laravel's validate() only
     *                         returns declared rule keys — a pre-validation merge alone can't
     *                         guarantee that). Used by delegation services to force a parent-scope
     *                         FK; empty for every other caller today.
     */
    public function execute(array $data, array $params = [])
    {
        DB::beginTransaction();
        try {
            $inlineData = [];

            $validData = $this->validateData($data);
            if (! empty($params)) {
                $validData = array_merge($validData, $params);
            }
            if (($held = ActionGate::holdsSave($this, $validData, $params)) !== null) {
                DB::commit();

                return $held; // it waits for approval: nothing is saved
            }
            $result = $this->process($validData, $inlineData);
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
        return validator(
            $data,
            ['name' => ['required', 'string', 'max:255'],
                'code' => ['required', 'string', 'max:255'],
                'district' => ['required', 'string', 'max:255'],
                'district_id' => ['required', 'integer'],
                'district_code' => ['required', 'string', 'max:255'],
                'region_id' => ['required', 'integer'],
                'region_code' => ['required', 'string', 'max:255'],
                'region' => ['required', 'string', 'max:255']],
            []
        )->validate();
    }

    public function process(array $validData, array $inlineData = []): array
    {
        $validData = $this->beforeCreate($validData);
        $model = WardsModel::create($validData);

        $data = $this->afterCreate($validData, $model->fresh());

        return Helpers::success($data, 'Record created successfully', 201);
    }

    public function beforeCreate($validData)
    {
        // Before Create
        $validData['created_by_id'] = Auth::id();

        // No custom field processing
        return $validData;
    }

    public function afterCreate($validData, WardsModel $model): WardsModel
    {
        // After Create
        // No custom field processing
        return $model;
    }
}
