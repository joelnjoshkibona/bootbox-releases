<?php

namespace App\Modules\Kernel\Access\Roles\Rules;

use App\Modules\Kernel\Access\Roles\RolesModel;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * user_locations.roles holds custom roles only. A main (system) role is a user's one main role
 * (user_locations.role_id on the primary row) and can never be stored as a location role.
 */
class CustomRoleId implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $role = RolesModel::query()->whereKey($value)->first(['id', 'role_type']);
        if ($role && $role->role_type !== 'custom') {
            $fail(__('A main role cannot be given as a location role. Set it as the user\'s main role instead.'));
        }
    }
}
