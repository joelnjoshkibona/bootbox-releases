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
 * Handles all group-level settings operations:
 *
 *   executeGroups() — GET /settings/groups     — all groups for the tabbed UI
 *   executeGroup()  — GET /settings/group/{g}  — single group
 *   executeSave()   — PUT /settings/group/{g}  — bulk save, then bust cache
 *   executePublic() — GET /settings/public     — public settings, no auth
 */
class SettingsGroupService
{
    /**
     * Metadata for known groups: label and Lucide icon name.
     * Any group not listed here is rendered with a fallback.
     */
    protected static array $groupMeta = [
        'general' => ['label' => 'General',          'icon' => 'Settings2'],
        'mail' => ['label' => 'Mail',              'icon' => 'Mail'],
        'storage' => ['label' => 'Storage',           'icon' => 'HardDrive'],
        'security' => ['label' => 'Security',          'icon' => 'ShieldCheck'],
        'branding' => ['label' => 'Branding',          'icon' => 'Palette'],
    ];

    // ─── Public entry points ──────────────────────────────────────────────────

    /**
     * Return all groups, each with their ordered settings.
     * Guarantees all known groups appear even when they have no DB rows yet.
     */
    public function executeGroups(): array
    {
        try {
            $settings = SettingsModel::effective()->orderBy('group')
                ->orderBy('sort_order')
                ->orderBy('key')
                ->get();

            $grouped = $settings->groupBy('group');
            $groups = $this->buildGroupsPayload($grouped);

            return Helpers::success(['groups' => $groups], __('messages.list_retrieved', ['resource' => 'Settings']));
        } catch (\Exception $e) {
            Refusals::rethrow($e);

            return Helpers::error($e->getMessage(), 500);
        }
    }

    /**
     * Return settings for a single group.
     */
    public function executeGroup(string $group): array
    {
        try {
            $settings = SettingsModel::effective()->where('group', $group)
                ->orderBy('sort_order')
                ->orderBy('key')
                ->get();

            $meta = self::$groupMeta[$group] ?? ['label' => ucfirst($group), 'icon' => 'Settings'];

            return Helpers::success([
                'group' => $group,
                'label' => $meta['label'],
                'icon' => $meta['icon'],
                'settings' => $this->formatSettings($settings),
            ], __('messages.retrieved', ['resource' => 'Group settings']));
        } catch (\Exception $e) {
            Refusals::rethrow($e);

            return Helpers::error($e->getMessage(), 500);
        }
    }

    /**
     * Bulk-save values for all settings in a group.
     * Skips read-only settings silently.
     * Validates each value against its own validation_rules.
     * Busts the cache after a successful save.
     */
    public function executeSave(array $data, string $group): array
    {
        DB::beginTransaction();
        try {
            $validated = $this->validateSavePayload($data);
            $result = $this->processSave($validated, $group);
            DB::commit();
            SettingsModel::bustCache();

            return Helpers::success($result, __('messages.updated', ['resource' => 'Settings']));
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Exception $e) {
            DB::rollBack();
            Refusals::rethrow($e);

            return Helpers::error($e->getMessage(), 500);
        }
    }

    /**
     * Return all is_public settings as a flat key→cast_value map.
     * No authentication required.
     */
    public function executePublic(): array
    {
        try {
            $settings = SettingsModel::effective()->where('is_public', true)
                ->orderBy('group')
                ->orderBy('sort_order')
                ->get();

            $result = [];
            foreach ($settings as $setting) {
                // A password-typed setting is never public-safe regardless
                // of its is_public flag -- excluded outright rather than
                // trusting that combination is never configured.
                if ($setting->type === 'password') {
                    continue;
                }
                $result[$setting->key] = $this->resolveValue($setting);
            }

            return Helpers::success($result, __('messages.list_retrieved', ['resource' => 'Settings']));
        } catch (\Exception $e) {
            Refusals::rethrow($e);

            return Helpers::error($e->getMessage(), 500);
        }
    }

    // ─── Private helpers ──────────────────────────────────────────────────────

    protected function validateSavePayload(array $data): array
    {
        $validator = Validator::make($data, [
            'settings' => 'required|array',
            'settings.*' => 'nullable',
        ]);

        if ($validator->fails()) {
            throw new ApplicationException(__('messages.validation_failed'), $validator->errors()->toArray());
        }

        return $validator->validated();
    }

    protected function processSave(array $validated, string $group): array
    {
        $incoming = $validated['settings'];
        $settings = SettingsModel::effective()->where('group', $group)->get()->keyBy('key');
        $errors = [];

        foreach ($incoming as $key => $value) {
            /** @var SettingsModel|null $setting */
            $setting = $settings->get($key);

            if (! $setting || $setting->is_readonly) {
                continue;
            }

            // The UI never receives a password-typed setting's real value
            // (toArray() masks it), so a blank submission means "leave
            // unchanged", not "clear it" -- the client has no way to submit
            // the actual current value back. Clear one explicitly via
            // PUT /settings/{uuid}/edit instead.
            if ($setting->type === 'password' && ($value === null || $value === '')) {
                continue;
            }

            // Per-setting validation rules
            if ($setting->rules() && $value !== null && $value !== '') {
                $v = Validator::make(
                    ['value' => $value],
                    ['value' => $setting->rules()]
                );
                if ($v->fails()) {
                    $errors[$key] = $v->errors()->get('value');

                    continue;
                }
            }

            $setting->rowForCurrentOrganization()->update([
                'value' => ($value === '' || $value === null) ? null : $value,
                'updated_by_id' => Auth::id(),
            ]);
        }

        if (! empty($errors)) {
            throw new ApplicationException(__('Validation failed for some settings'), $errors);
        }

        // Return the freshly saved group
        $updated = SettingsModel::effective()->where('group', $group)
            ->orderBy('sort_order')
            ->orderBy('key')
            ->get();

        return [
            'group' => $group,
            'settings' => $this->formatSettings($updated),
        ];
    }

    protected function buildGroupsPayload($grouped): array
    {
        $groups = [];

        // Emit known groups in declared order (guarantees consistent tab order)
        foreach (array_keys(self::$groupMeta) as $groupKey) {
            $meta = self::$groupMeta[$groupKey];
            $groups[] = [
                'group' => $groupKey,
                'label' => $meta['label'],
                'icon' => $meta['icon'],
                'settings' => $this->formatSettings($grouped->get($groupKey) ?? collect([])),
            ];
        }

        // Append any extra groups found in the DB that aren't in $groupMeta
        foreach ($grouped->keys() as $groupKey) {
            if (! array_key_exists($groupKey, self::$groupMeta)) {
                $groups[] = [
                    'group' => $groupKey,
                    'label' => ucfirst($groupKey),
                    'icon' => 'Settings',
                    'settings' => $this->formatSettings($grouped->get($groupKey)),
                ];
            }
        }

        return $groups;
    }

    /**
     * Format a collection of SettingsModel records for API output.
     * Includes the resolved value (DB → env → default) alongside the raw DB value,
     * plus the current env value hint for env-backed settings.
     */
    protected function formatSettings($settings): array
    {
        return $settings->map(function (SettingsModel $setting) {
            // A password-typed setting's real value never leaves the
            // server -- value/resolved_value/env_value are all masked, and
            // has_value tells the UI whether one is actually stored, so it
            // can still show "configured" vs "not configured" without ever
            // receiving the secret itself.
            $isSecret = $setting->type === 'password';

            return [
                'uuid' => $setting->uuid,
                'key' => $setting->key,
                'group' => $setting->group,
                'label' => $setting->label,
                'value' => $isSecret ? null : $setting->value,
                'resolved_value' => $isSecret ? null : $this->resolveValue($setting),
                'type' => $setting->type,
                'options' => $setting->choices(),
                'default_value' => $setting->default_value,
                'validation_rules' => $setting->rules(),
                'is_public' => $setting->is_public,
                'is_readonly' => $setting->is_readonly,
                'is_env_backed' => $setting->is_env_backed,
                'env_key' => $setting->env_key,
                // env_value lets the UI show a hint like "Currently: smtp.mailgun.org (from .env)"
                'env_value' => (! $isSecret && $setting->is_env_backed && $setting->env_key)
                                        ? SettingsModel::envFallback($setting->env_key)
                                        : null,
                'has_value' => $setting->hasStoredValue(),
                'sort_order' => $setting->sort_order,
                'description' => $setting->description,
            ];
        })->values()->toArray();
    }

    /**
     * Resolve the effective value: DB → envFallback → default_value → null.
     */
    protected function resolveValue(SettingsModel $setting): mixed
    {
        $value = $setting->value;

        if ($value === null && $setting->is_env_backed && $setting->env_key) {
            $value = SettingsModel::envFallback($setting->env_key);
        }

        if ($value === null) {
            $value = $setting->default_value;
        }

        if ($value === null) {
            return null;
        }

        return SettingsModel::castValue($value, $setting->type);
    }
}
