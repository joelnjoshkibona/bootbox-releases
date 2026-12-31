<?php

namespace App\Modules\Kernel\Access\Roles\Rules;

use App\Modules\Kernel\Access\Roles\RolesModel;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The Developer role belongs to the platform's own account (UsersModel::DEVELOPER): it holds every permission,
 * including the platform-only ones, and is never given to anyone. Every place that sets a user's role uses this rule.
 */
class AssignableRole implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ((string) $value === (string) RolesModel::DEVELOPER) {
            $fail(__('The Developer role cannot be given to anyone.'));
        }
    }
}
