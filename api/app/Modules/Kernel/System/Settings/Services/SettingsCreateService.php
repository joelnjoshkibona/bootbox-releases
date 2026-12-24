<?php

namespace App\Modules\Kernel\System\Settings\Services;

use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Gated to `Settings.create` -- deliberately not a general admin feature.
 * A setting only does anything once some backend call site actually reads it
 * via `SettingsModel::getSetting('key')`; a UI-created key is otherwise inert
 * (same "orphaned metadata" reasoning as NotificationActionsCreateService).
 * This exists as a developer-facing authoring convenience -- create the
 * metadata row here, then go add the code that reads it -- not a way for a
 * regular admin to invent new configuration out of thin air. Deliberately
 * only ever granted to a fully-trusted role.
 */
class SettingsCreateService
{
    public const VALID_TYPES = ['string', 'integer', 'float', 'boolean', 'select', 'color', 'password', 'email', 'url', 'textarea', 'json', 'code', 'wysiwyg'];

    public function execute(array $data): array
    {
        DB::beginTransaction();
        try {
            $validated = $this->validateData($data);
            $validated['created_by_id'] = Auth::id();
            $setting = SettingsModel::create($validated);
            DB::commit();
            SettingsModel::bustCache();

            return Helpers::success($setting->fresh()->toArray(), __('messages.created', ['resource' => 'Setting']), 201);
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
        $validator = Validator::make($data, [
            // Matches the seeded key shape (snake_case) -- not a hard DB
            // constraint, just consistency with every existing key.
            'key' => ['required', 'string', 'max:100', 'unique_in_org:settings,key', 'regex:/^[a-z0-9_]+$/'],
            'group' => ['required', 'string', 'max:100'],
            'label' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', 'in:'.implode(',', self::VALID_TYPES)],
            'value' => ['nullable', 'string'],
            'options' => ['nullable', 'array'],
            'options.*.label' => ['required_with:options', 'string'],
            'options.*.value' => ['required_with:options', 'string'],
            'default_value' => ['nullable', 'string'],
            // A malformed rule string here would silently break every future
            // edit to this setting (SettingsEditService feeds it straight
            // into Validator::make()) -- fail loudly now instead.
            'validation_rules' => ['nullable', 'string', function ($attribute, $value, $fail) {
                if (! $value) {
                    return;
                }
                try {
                    Validator::make(['value' => null], ['value' => $value])->passes();
                } catch (\Throwable $e) {
                    $fail('These validation rules are not a valid Laravel rule string: '.$e->getMessage());
                }
            }],
            'description' => ['nullable', 'string'],
            'is_public' => ['nullable', 'boolean'],
            'is_readonly' => ['nullable', 'boolean'],
            'is_env_backed' => ['nullable', 'boolean'],
            'env_key' => ['nullable', 'string', 'max:100', 'required_if:is_env_backed,true'],
            'sort_order' => ['nullable', 'integer'],
        ], [
            'key.regex' => 'Key must be lowercase snake_case, matching every existing setting key.',
        ]);

        if ($validator->fails()) {
            throw new ApplicationException(__('messages.validation_failed'), $validator->errors()->toArray());
        }

        $validated = $validator->validated();

        // select requires at least one option, or the frontend renders an
        // empty dropdown with nothing pickable.
        if (($validated['type'] ?? null) === 'select' && empty($validated['options'])) {
            throw new ApplicationException(__('messages.validation_failed'), ['options' => ['A select-type setting needs at least one option.']]);
        }

        return $validated;
    }
}
