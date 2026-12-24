<?php

namespace App\Modules\Kernel\System\Logs\Services;

use App\Modules\Kernel\System\Logs\Jobs\SaveErrorLog;
use App\Platform\Services\BaseService;
use App\Platform\Support\RequestContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * An error the phone app reports becomes a row of Logs › Errors, module "Phone app". The report comes before sign-in too,
 * so it needs no account and names no user; the phone masks what its message may quote, and its log holds nothing
 * personal. The request id is the failed request's own, so the details lead to it.
 */
final class AppErrorsCreateService extends BaseService
{
    public const MODULE = 'Phone app';

    protected function rules(array $data, array $params): array
    {
        $word = ['nullable', 'string', 'max:100'];

        return [
            'area' => ['required', 'string', 'max:40', 'regex:/\A[\w.-]+\z/'],
            'message' => ['required', 'string', 'max:2000'],
            'times' => ['required', 'integer', 'min:1', 'max:1000000'],
            'happened_at' => ['required', 'date'],
            'version' => ['required', 'string', 'max:40'],
            'build' => $word,
            'android' => $word,
            'phone' => $word,
            'page' => ['nullable', 'string', 'max:200'],
            'request_id' => ['nullable', 'string', 'regex:/\A[A-Za-z0-9-]{8,64}\z/'],
            'log' => ['present', 'array', 'max:200'],
            'log.*' => ['string', 'max:4100'],
        ];
    }

    protected function process(array $valid, array $params): array
    {
        // "TypeError: … at load app.js:1:2345 < app.js:1:99": the words, then the places
        $places = preg_match('/\A(.*?) at ((?:\S+ ){0,2}\S+:\d+.*)\z/s', $valid['message'], $m) ? explode(' < ', $m[2]) : [];
        $message = $places ? $m[1] : $valid['message'];

        SaveErrorLog::dispatch([
            'request_id' => $valid['request_id'] ?? (string) Str::uuid(),
            'event_sequence' => RequestContext::nextSequence(),
            'occurred_at' => RequestContext::getOccurredAt(),
            'module' => self::MODULE,
            'action' => $valid['area'],
            'message' => $message,
            'stack_trace' => implode("\n", $places),
            'context' => [
                // the admin's notice goes once an hour for the same error: its words and its first place say which it is
                'exception_class' => Str::before($message, ':'),
                'file' => $places[0] ?? $message,
                'environment' => config('app.env'),
                'phone_app' => [
                    'version' => $valid['version'],
                    'build' => $valid['build'] ?? null,
                    'android' => $valid['android'] ?? null,
                    'phone' => $valid['phone'] ?? null,
                    'page' => $valid['page'] ?? null,
                    'times' => (int) $valid['times'],
                    'happened_at' => Carbon::parse($valid['happened_at'])->toIso8601String(),
                    'log' => $valid['log'],
                ],
            ],
        ]);

        return $this->ok(null, 'Report received', 201);
    }
}
