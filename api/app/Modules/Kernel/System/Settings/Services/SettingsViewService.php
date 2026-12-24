<?php

namespace App\Modules\Kernel\System\Settings\Services;

use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\Validator;

/**
 * Retrieve a single setting record by UUID.
 */
class SettingsViewService
{
    protected static array $eagerLoadRelationships = ['creator', 'updater'];

    public function execute(array $params = []): array
    {
        try {
            $validParams = $this->validateParams($params);

            $setting = SettingsModel::where('uuid', $validParams['uuid'])->first();

            if (! $setting) {
                throw new ApplicationException(__('messages.not_found', ['resource' => 'Setting']));
            }

            $setting->load(self::$eagerLoadRelationships);

            return Helpers::success($setting->toArray(), __('messages.retrieved', ['resource' => 'Setting']));
        } catch (ApplicationException $e) {
            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            return Helpers::error($e->getMessage(), 500);
        }
    }

    protected function validateParams(array $params): array
    {
        $validator = Validator::make($params, [
            'uuid' => 'required|string',
        ]);

        if ($validator->fails()) {
            throw new ApplicationException(__('messages.validation_failed'), $validator->errors()->toArray());
        }

        return $validator->validated();
    }
}
