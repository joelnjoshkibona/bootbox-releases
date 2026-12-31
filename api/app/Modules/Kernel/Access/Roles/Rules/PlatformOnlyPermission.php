<?php

namespace App\Modules\Kernel\Access\Roles\Rules;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** permissions of platform tools (Menu Management) are held by no organization role. */
class PlatformOnlyPermission implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (PermissionsModel::query()->where('name', $value)->whereIn('module', MainRoles::platformOnlyModules())->exists()) {
            $fail(__(':permission is a platform permission and cannot be given to an organization role.', ['permission' => $value]));
        }
    }
}
