<?php

namespace App\Platform\Support\Sms;

/**
 * every SMS (alerts, approval notices and a product's own messages) leaves through one gateway, chosen by
 * SMS_DRIVER: log (the default and the demo: written to the log, counts as sent), fake (tests: recorded, can be told
 * to fail) or njiwa (the real network; its keys live only in .env). A send never throws: it answers what happened. The
 * reference names the message (notification-{id}, …); Njiwa keeps it and uses it so a
 * retried call never sends twice.
 */
interface SmsGateway
{
    public function send(string $to, string $text, ?string $reference = null): SmsResult;
}
