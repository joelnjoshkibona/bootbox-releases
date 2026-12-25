<?php

namespace App\Modules\Kernel\System\Logs\Middlewares;

use App\Modules\Kernel\System\Logs\Jobs\SaveRequestLog;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\RequestContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use JsonException;
use Throwable;

class RequestLoggingMiddleware
{
    /**
     * Request body keys whose values are replaced with [REDACTED] before logging.
     * Matched case-insensitively; substring match (e.g. "password" catches "new_password").
     */
    private const REDACTED_KEYS = [
        'password', 'token', 'secret', 'api_key', 'apikey',
        'authorization', 'cookie', 'credit_card', 'cvv', 'ssn', 'pin',
        // Sign-in codes and invitation tokens.
        'code', 'otp', 'invite',
    ];

    private const LOG_RATE_CAP = 300; // max request logs per user/IP per decay window

    private const LOG_RATE_DECAY = 60;  // decay window in seconds

    public function handle(Request $request, Closure $next)
    {
        // An app names its request, so its log and this one can be matched; anything else than a plain id gets one of ours.
        $requestId = self::plainRequestId($request->headers->get('X-Request-ID')) ?? (string) hrtime(true);
        $request->headers->set('X-Request-ID', $requestId);
        $request->headers->set('X-Request-Start', microtime(true));

        // Initialize request-scoped event sequencing
        RequestContext::init($requestId);

        try {
            $response = $next($request);
            $response->headers->set('X-Request-ID', $requestId);

            return $response;
        } catch (Throwable $exception) {
            $request->attributes->set('_log_exception', $exception);
            throw $exception;
        }
    }

    /** The id an app gave its request when it is a plain one (8 to 64 letters, digits and hyphens), else null. */
    public static function plainRequestId(?string $sent): ?string
    {
        return preg_match('/\A[A-Za-z0-9-]{8,64}\z/', (string) $sent) ? $sent : null;
    }

    public function terminate(Request $request, $response)
    {
        $this->logRequest($request, $response, $request->attributes->get('_log_exception'));
    }

    protected function logRequest(Request $request, $response = null, ?Throwable $exception = null)
    {
        if ($request->method() == 'OPTIONS') {
            return;
        }
        // A request answered before handle() ran (the 503 while a deploy keeps the site in maintenance mode) has no
        // request id or start time: request_logs.request_id is NOT NULL, so logging it failed with SQLSTATE 23000.
        if (! $request->headers->has('X-Request-ID')) {
            return;
        }

        if ($request->attributes->get('_skip_request_log')) {
            return;
        }

        $statusCode = $response ? $response->getStatusCode() : ($exception ? 500 : null);

        // Skip successful read requests — not state-changing, no debug value
        if (in_array($request->method(), ['GET', 'HEAD']) && $statusCode !== null && $statusCode < 400) {
            return;
        }

        // Per-user/IP rate cap to prevent log flooding
        $rateLimitKey = 'req_log:'.(auth()->id() ?? 'ip:'.$request->ip());
        if (RateLimiter::tooManyAttempts($rateLimitKey, self::LOG_RATE_CAP)) {
            return;
        }
        RateLimiter::hit($rateLimitKey, self::LOG_RATE_DECAY);

        $duration = microtime(true) - $request->headers->get('X-Request-Start');
        $requestId = $request->headers->get('X-Request-ID');

        $responseBody = null;
        if ($statusCode && $statusCode >= 400 && $response) {
            $body = $response->getContent();
            $responseBody = strlen($body) > 2048 ? substr($body, 0, 2048).'...[truncated]' : $body;
        }

        // Resolve route name
        $routeName = $request->route()?->getName();

        SaveRequestLog::dispatch([
            'request_id' => $requestId,
            'event_sequence' => RequestContext::nextSequence(),
            'occurred_at' => RequestContext::getOccurredAt(),
            'url' => $this->loggedUrl($request),
            'route_name' => $routeName,
            'method' => $request->method(),
            'headers' => $this->safeJsonEncode($this->redact($request->headers->all())),
            'payload' => $this->safeJsonEncode($this->redact($request->all())),
            'ip_address' => $request->ip(),
            'user_agent' => RequestContext::userAgent($request),
            // request_logs.user_id is an unsigned bigint, so -1 is not a valid
            // sentinel there (MySQL strict mode rejects it outright — this only
            // went unnoticed under the old SQLite-memory test setup, which
            // doesn't enforce unsigned column ranges). Use null instead.
            'user_id' => app()->environment('testing') ? null : (auth()->id() ?? UsersModel::SYSTEM),
            'response_status' => $statusCode,
            'response_body' => $responseBody,
            // The clock may be set back while a request runs, and the column takes no negative number.
            'duration' => min(4294967295, max(0, (int) round($duration * 1000))),
            // The exception itself is written to error_logs (SaveErrorLog); request_logs has no column for it.
        ]);

    }

    /**
     * The request URL with the values of sensitive query keys hidden (an invitation link carries `?invite=<token>`, which
     * must never reach the log). Same key rules as the body redaction.
     */
    public function loggedUrl(Request $request): string
    {
        $query = $request->query();
        if ($query === []) {
            return $request->url();
        }

        return $request->url().'?'.http_build_query($this->redact($query));
    }

    /**
     * Recursively replace values of sensitive keys with [REDACTED], and
     * replace uploaded files (single, or arrays/nested arrays of them —
     * e.g. multipart fields like `files[]` or `documents[0][file]`) with a
     * safe, JSON-serializable descriptor. File CONTENT is never logged;
     * only metadata useful for debugging an upload is kept. The error log uses it too.
     */
    public function redact(array $data): array
    {
        $result = [];
        foreach ($data as $key => $value) {
            if ($value instanceof UploadedFile) {
                $result[$key] = $this->describeUploadedFile($key, $value);

                continue;
            }
            $lower = strtolower((string) $key);
            $isSensitive = false;
            foreach (self::REDACTED_KEYS as $sensitive) {
                if (str_contains($lower, $sensitive)) {
                    $isSensitive = true;
                    break;
                }
            }
            // A sensitive key hides its whole value, arrays included (headers arrive as lists: authorization => [...]).
            if (! $isSensitive && is_array($value)) {
                $result[$key] = $this->redact($value);

                continue;
            }
            $result[$key] = $isSensitive ? '[REDACTED]' : $value;
        }

        return $result;
    }

    /**
     * Build a diagnostic-friendly, JSON-safe descriptor for an uploaded
     * file. Never includes file content — only metadata.
     */
    protected function describeUploadedFile(string $fieldName, UploadedFile $file): array
    {
        return [
            '__type' => 'uploaded_file',
            'field' => $fieldName,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'size_bytes' => $file->isValid() ? $file->getSize() : null,
            'error' => $file->getError(),
        ];
    }

    /**
     * json_encode() a value for a JSON column, guaranteed to never throw
     * and to always return a syntactically valid JSON string.
     *
     * Strategy: JSON_THROW_ON_ERROR to detect any encoding failure (e.g. a
     * future field type json_encode() can't represent), then fall back to
     * a small, still-valid JSON object describing the failure rather than
     * letting a bad value take down request logging — and, by extension,
     * the request being logged. JSON_PARTIAL_OUTPUT_ON_ERROR is
     * deliberately not used instead, because silently dropping the
     * offending value inline can still yield misleading logs; an explicit
     * error marker is clearer to a reader of the log.
     */
    protected function safeJsonEncode(array $data): string
    {
        try {
            return json_encode($data, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            return json_encode([
                '__json_encode_error' => $exception->getMessage(),
            ]) ?: '{"__json_encode_error":"unknown"}';
        }
    }
}
