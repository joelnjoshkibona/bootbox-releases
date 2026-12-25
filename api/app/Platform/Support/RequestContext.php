<?php

namespace App\Platform\Support;

use Illuminate\Http\Request;

/**
 * RequestContext
 *
 * Request-scoped singleton that tracks a monotonic event sequence.
 * Every log event or queue dispatch during a request gets the next
 * sequence number, providing a ground-truth ordering of events
 * regardless of when the DB record is actually written.
 *
 * Usage:
 *   $seq = RequestContext::nextSequence();  // 1, 2, 3, ...
 *   $id  = RequestContext::getRequestId();
 *   $at  = RequestContext::getOccurredAt(); // microtime for this event
 */
class RequestContext
{
    /** The characters a log's user_agent column holds (request_logs, login_history: a string of 255). */
    public const USER_AGENT_LENGTH = 255;

    private static int $sequence = 0;

    private static ?string $requestId = null;

    /**
     * Initialize at the start of a request (called from middleware).
     */
    public static function init(string $requestId): void
    {
        self::$requestId = $requestId;
        self::$sequence = 0;
    }

    /**
     * Get the next monotonic sequence number for this request.
     * Each call increments: 1, 2, 3, ...
     */
    public static function nextSequence(): int
    {
        return ++self::$sequence;
    }

    /**
     * Get the current request ID.
     */
    public static function getRequestId(): ?string
    {
        return self::$requestId;
    }

    /**
     * The request's User-Agent as a log keeps it: empty when the request sent none (a script, a health check), cut to
     * the column's length, and in valid UTF-8. A header is the client's to send: a null or one longer than the column
     * failed the insert on MySQL and the row was lost.
     */
    public static function userAgent(?Request $request = null): string
    {
        $agent = (string) ($request ?? request())->userAgent();

        return mb_substr(mb_scrub($agent, 'UTF-8'), 0, self::USER_AGENT_LENGTH, 'UTF-8');
    }

    /**
     * Get a precise microsecond timestamp for when this event occurred.
     */
    public static function getOccurredAt(): string
    {
        return now()->format('Y-m-d H:i:s.u');
    }

    /**
     * Reset (for testing or queue worker context where there's no HTTP request).
     */
    public static function reset(): void
    {
        self::$sequence = 0;
        self::$requestId = null;
    }
}
