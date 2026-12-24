<?php

namespace App\Modules\Kernel\Access\Auth\Permissions;

use Illuminate\Validation\Validator;

/**
 * permission values stored in JSON are names (Module.action) that exist in permissions.name,
 * and a name is never both granted and denied on one assignment row.
 */
class PermissionNameRules
{
    /** @return array<string, array> rules for granted_permissions / denied_permissions and their values */
    public static function grantsAndDenies(): array
    {
        return [
            'granted_permissions' => ['nullable', 'array'],
            'granted_permissions.*' => ['string', 'exists:permissions,name'],
            'denied_permissions' => ['nullable', 'array'],
            'denied_permissions.*' => ['string', 'exists:permissions,name'],
        ];
    }

    /** Adds an error on denied_permissions when a name is in both lists of $data. */
    public static function rejectGrantedAndDenied(Validator $validator, array $data): void
    {
        $both = array_values(array_intersect((array) ($data['granted_permissions'] ?? []), (array) ($data['denied_permissions'] ?? [])));
        if ($both) {
            $validator->errors()->add('denied_permissions', 'A permission cannot be both granted and denied: '.implode(', ', $both).'.');
        }
    }
}
