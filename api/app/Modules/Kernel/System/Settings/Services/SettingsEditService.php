<?php

namespace App\Modules\Kernel\System\Settings\Services;

use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use App\Platform\Support\Refusals;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Update the value of a single setting by UUID.
 * Respects is_readonly and per-setting validation_rules.
 * Busts the settings cache on success.
 */
class SettingsEditService
{
    public function execute(array $data, array $params = []): array
    {
        DB::beginTransaction();
        try {
            $validParams = $this->validateParams($params);

            $setting = SettingsModel::where('uuid', $validParams['uuid'])->first();

            if (! $setting) {
                DB::rollBack();

                return Helpers::error(__('messages.not_found', ['resource' => 'Setting']), 404);
            }

            if ($setting->is_readonly) {
                DB::rollBack();

                return Helpers::error(__('messages.readonly_setting'), 422);
            }

            $validated = $this->validateData($data, $setting);
            $result = $this->process($validated, $setting);

            DB::commit();

            return Helpers::success($result, __('messages.updated', ['resource' => 'Setting']));
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            DB::rollBack();
            Refusals::rethrow($e);

            return Helpers::error($e->getMessage(), 500);
        }
    }

    protected function validateParams(array $params): array
    {
        $validator = Validator::make($params, [
            'uuid' => 'required|string|exists:'.SettingsModel::TABLE.',uuid',
        ]);

        if ($validator->fails()) {
            throw new ApplicationException(__('messages.validation_failed'), $validator->errors()->toArray());
        }

        return $validator->validated();
    }

    protected function validateData(array $data, SettingsModel $setting): array
    {
        // Start with a permissive nullable rule, then overlay the setting's own rules
        $rules = ['value' => 'nullable'];

        if ($setting->rules()) {
            $rules['value'] = $setting->rules();
        }

        $validator = Validator::make($data, $rules);

        if ($validator->fails()) {
            throw new ApplicationException(__('messages.validation_failed'), $validator->errors()->toArray());
        }

        return $validator->validated();
    }

    protected function process(array $validated, SettingsModel $setting): array
    {
        $setting = $setting->rowForCurrentOrganization();
        $setting->update([
            'value' => isset($validated['value']) && $validated['value'] !== '' ? $validated['value'] : null,
            'updated_by_id' => Auth::id(),
        ]);

        $setting->refresh()->load(['creator', 'updater']);

        // Invalidate cache so next getSetting() call re-loads from DB
        SettingsModel::bustCache();

        return $setting->toArray();
    }
}
