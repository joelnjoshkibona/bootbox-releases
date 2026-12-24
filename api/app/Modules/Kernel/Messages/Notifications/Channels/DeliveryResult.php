<?php

namespace App\Modules\Kernel\Messages\Notifications\Channels;

/** What a channel's send() reports: sent (with the provider's reference, if any) or failed with the reason. */
final class DeliveryResult
{
    private function __construct(public readonly bool $ok, public readonly ?string $ref = null, public readonly ?string $error = null) {}

    public static function sent(?string $ref = null): self
    {
        return new self(true, $ref);
    }

    public static function failed(string $error): self
    {
        return new self(false, null, $error);
    }
}
