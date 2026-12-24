<?php

namespace App\Modules\Custom\Work\Scenarios\Services;

use App\Modules\Kernel\Access\Auth\Services\Password\PasswordPolicy;
use Closure;
use Illuminate\Validation\Rules\Password;

/** The platform's password rule, and one of the product's: a password may not carry the organization's word "gate". */
class ScenariosPasswordPolicy extends PasswordPolicy
{
    public function rule(): Password
    {
        return parent::rule()->rules([function (string $attribute, mixed $value, Closure $fail) {
            if (is_string($value) && str_contains(strtolower($value), 'gate')) {
                $fail(__('A password may not contain the word "gate".'));
            }
        }]);
    }
}
