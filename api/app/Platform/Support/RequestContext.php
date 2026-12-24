<?php

namespace App\Platform\Support;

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
