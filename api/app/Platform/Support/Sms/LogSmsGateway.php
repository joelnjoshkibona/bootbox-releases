<?php

namespace App\Platform\Support\Sms;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** the demo's and the default driver: the message goes to the log and counts as sent (provider_ref log-{ulid}). */
class LogSmsGateway implements SmsGateway
{
    public function send(string $to, string $text, ?string $reference = null): SmsResult
    {
        $ref = 'log-'.Str::ulid();
        Log::info('sms', ['to' => $to, 'text' => $text, 'ref' => $ref]);

        return SmsResult::sent($ref);
    }
}
