<?php

namespace App\Modules\Kernel\Access\Auth\Services\Auth;

/** An import field's `normalize`: a phone number as it is kept (E.164), so a file's "0754 000 111" finds its record. */
class PhoneAsStored
{
    public function normalize(string $value): ?string
    {
        return LoginIdentifier::normalizePhone($value);
    }
}
