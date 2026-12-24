<?php

namespace App\Modules\Kernel\Access\Auth\SignIn;

/** A sign-in method's refusal: canceled (back to the form, nothing said), unverified, not_invited or failed. */
class SignInRefused extends \RuntimeException
{
    public function __construct(public readonly string $reason, public readonly ?string $email = null)
    {
        parent::__construct($reason);
    }
}
