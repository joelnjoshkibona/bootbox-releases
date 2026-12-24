<?php

namespace App\Modules\Kernel\Access\Auth\Services\Password;

use App\Modules\Kernel\System\Settings\SettingsModel;
use Illuminate\Validation\Rules\Password;

/**
 * The one password rule: at least the Minimum Password Length setting (Settings › Security), upper and lower case
 * letters, a number and a symbol. Every place a password is chosen validates with it, and the sign-up screens show the
 * length it asks for.
 */
class PasswordPolicy
{
    /** The setting's own bounds; a value outside them is brought back inside rather than weakening the rule. */
    private const SHORTEST = 6;

    private const LONGEST = 32;

    public function minLength(): int
    {
        return min(self::LONGEST, max(self::SHORTEST, (int) SettingsModel::getSetting('password_min_length', 8)));
    }

    public function rule(): Password
    {
        return Password::min($this->minLength())->mixedCase()->numbers()->symbols();
    }
}
