<?php

namespace App\Platform\Support\Sms;

use App\Platform\Support\AppLog;
use Illuminate\Support\Facades\Http;

/**
 * the real network, as the Njiwa API handbook (Public API v1) describes it. NJIWA_BASE_URL (ending in /v1)
 * and NJIWA_API_KEY come from .env only; .env.example keeps them empty. POST {base}/messages {phone, body, category:
 * transactional, client_ref} with the key as a bearer token and the reference as the Idempotency-Key, so a retried call
 * never sends twice; the answer's uuid is the provider reference. Njiwa picks the SIM, so there is no sender id.
 */
class NjiwaSmsGateway implements SmsGateway
{
    public function __construct(private readonly ?string $baseUrl, private readonly ?string $apiKey) {}

    public function send(string $to, string $text, ?string $reference = null): SmsResult
    {
        if (! $this->baseUrl || ! $this->apiKey) {
            return SmsResult::failed('The SMS gateway is not set up (NJIWA_BASE_URL, NJIWA_API_KEY).');
        }
        $payload = ['phone' => $to, 'body' => $text, 'category' => 'transactional'];
        $request = Http::withToken($this->apiKey)->acceptJson()->asJson()->timeout(15);
        if ($reference !== null) {
            $payload['client_ref'] = $reference;
            $request = $request->withHeaders(['Idempotency-Key' => self::idempotencyKey($reference)]);
        }
        $started = microtime(true);
        try {
            $response = $request->post(rtrim($this->baseUrl, '/').'/messages', $payload);
        } catch (\Throwable $e) {
            AppLog::error('Sms', 'send.unreachable', 'The SMS gateway could not be reached', AppLog::reason($e) + ['ms' => self::ms($started)]);

            return SmsResult::failed($e->getMessage());
        }
        if (! $response->successful()) {
            $errors = collect((array) $response->json('errors'))->flatten()->filter(fn ($e) => is_string($e))->implode(' ');
            $why = $errors !== '' ? $errors : (string) ($response->json('message') ?? '');

            AppLog::warning('Sms', 'send.refused', 'The SMS gateway refused a message', ['status' => $response->status(), 'ms' => self::ms($started)]);

            return SmsResult::failed(trim('The SMS gateway answered '.$response->status().'. '.$why));
        }
        AppLog::info('Sms', 'send.done', 'SMS accepted by the gateway', ['status' => $response->status(), 'ms' => self::ms($started)]);

        return SmsResult::sent((string) ($response->json('uuid') ?? $response->json('data.uuid') ?? 'njiwa'));
    }

    private static function ms(float $started): int
    {
        return (int) round((microtime(true) - $started) * 1000);
    }

    /** The same reference always gives the same UUID-shaped key (Njiwa replays a retry with it for 24 hours). */
    public static function idempotencyKey(string $reference): string
    {
        $h = md5('bootbox-sms:'.$reference);

        return substr($h, 0, 8).'-'.substr($h, 8, 4).'-'.substr($h, 12, 4).'-'.substr($h, 16, 4).'-'.substr($h, 20, 12);
    }
}
