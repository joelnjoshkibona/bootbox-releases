<?php

namespace App\Platform\Rules;

use App\Modules\Kernel\Places\Locations\Services\LocationContextService;
use App\Modules\Kernel\Users\Users\UsersModel;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Auth;

class AccessibleLocation implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $user = Auth::user();
        if (! $user instanceof UsersModel) {
            return;
        }

        if (! app(LocationContextService::class)->canUserAccessLocation($user, (int) $value)) {
            $fail(__('The selected :attribute is outside your assigned locations.'));
        }
    }
}
