<?php

namespace App\Modules\Kernel\Messages\Notifications;

use App\Modules\Kernel\Organizations\Organizations\OrganizationSettings;
use App\Modules\Kernel\System\Settings\SettingsModel;

/**
 * An organization's notification rules: which of the platform's notification actions it has switched off for itself.
 * The actions themselves are one list for the whole platform; switching one here never reaches another organization.
 * Sign-in and account messages (`auth.*`, `user.*`) are always on: without them no one could sign in or be invited.
 */
class NotificationRules
{
    public const SETTING = 'notifications_off';

    public const ALWAYS_ON = ['auth.', 'user.'];

    public static function alwaysOn(string $actionKey): bool
    {
        foreach (self::ALWAYS_ON as $prefix) {
            if (str_starts_with($actionKey, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> the action keys the current organization has switched off */
    public static function off(): array
    {
        $value = SettingsModel::getSetting(self::SETTING, []);
        $keys = is_string($value) ? (json_decode($value, true) ?: []) : (array) $value;

        return array_values(array_filter($keys, 'is_string'));
    }

    /** Whether the current organization sends this action (always true outside an organization). */
    public static function isOn(string $actionKey): bool
    {
        return self::alwaysOn($actionKey) || ! in_array($actionKey, self::off(), true);
    }

    public static function set(string $actionKey, bool $on): void
    {
        $off = array_values(array_diff(self::off(), [$actionKey]));
        if (! $on) {
            $off[] = $actionKey;
        }
        sort($off);
        OrganizationSettings::put(self::SETTING, json_encode($off));
    }
}
