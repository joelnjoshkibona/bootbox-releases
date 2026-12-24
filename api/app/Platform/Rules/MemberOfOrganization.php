<?php

namespace App\Platform\Rules;

use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** A user who works in the current organization (membership lives on user_locations). */
class MemberOfOrganization implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $member = UserLocationsModel::query()
            ->where('user_id', (int) $value)
            ->whereIn('location_id', LocationsModel::query()->select('id'))
            ->exists();
        if (! $member) {
            $fail('The selected :attribute does not work in this organization.');
        }
    }
}
