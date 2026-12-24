<?php

namespace App\Platform\Support\Sms;

/** What one send did: ok with the provider's reference, or not ok with the error. */
final class SmsResult
{
    public function __construct(public readonly bool $ok, public readonly ?string $ref = null, public readonly ?string $error = null) {}

    public static function sent(string $ref): self
    {
        return new self(true, $ref);
    }

    public static function failed(string $error): self
    {
        return new self(false, null, mb_substr($error, 0, 2000));
    }
}
