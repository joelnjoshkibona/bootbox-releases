<?php

namespace App\Platform\Support;

use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use Illuminate\Support\Facades\Log;

/**
 * everything built writes to the log users can read. On the server that is the product's Logs, never only
 * Laravel's own file: a line here is an APP_LOG row of activity_logs (Logs › Activity, platform only; no organization, so
 * it stays out of an organization's Recent activity) and is mirrored to Laravel's log.
 *
 * What a line carries: a process starting and ending with its counts, a call to another system with its outcome (the
 * status, a reason code, how long; never the body), a failure with its reason (an exception's class or a code), a retry
 * or a give-up. Never personal content: the context keeps numbers, booleans and short codes or ids (letters, digits,
 * `_ . : -`, up to 64); anything else is dropped. A repeated line (same module and action) is throttled: the first five,
 * then every tenth, so a loop cannot flood the logs. Logging never breaks the feature that logs.
 *
 *     AppLog::info('Announcements', 'dispatch.done', 'Announcement sent', ['announcement_id' => 12, 'queued' => 340]);
 *     AppLog::warning('Push', 'send.refused', 'Firebase refused a phone', ['status' => 404, 'code' => 'UNREGISTERED']);
 */
final class AppLog
{
    public const TYPE = 'APP_LOG';

    private const FIRST = 5;

    private const EVERY = 10;

    /** @var array<string, int> how many times each module.action was asked for in this process */
    private static array $seen = [];

    public static function info(string $module, string $action, string $message, array $context = []): void
    {
        self::write('info', $module, $action, $message, $context);
    }

    public static function warning(string $module, string $action, string $message, array $context = []): void
    {
        self::write('warning', $module, $action, $message, $context);
    }

    public static function error(string $module, string $action, string $message, array $context = []): void
    {
        self::write('error', $module, $action, $message, $context);
    }

    /** A failure's reason without its content: the exception's class (and code, when it has one). */
    public static function reason(\Throwable $e): array
    {
        return ['exception' => class_basename($e)] + ($e->getCode() ? ['code' => (string) $e->getCode()] : []);
    }

    /** Forget the throttle counters (a test, or a long-running worker between jobs). */
    public static function reset(): void
    {
        self::$seen = [];
    }

    private static function write(string $level, string $module, string $action, string $message, array $context): void
    {
        $key = $module.'.'.$action;
        $n = self::$seen[$key] = (self::$seen[$key] ?? 0) + 1;
        if ($n > self::FIRST && $n % self::EVERY !== 0) {
            return;
        }
        $safe = self::safe($context) + ['level' => $level] + ($n > self::FIRST ? ['repeat' => $n] : []);
        try {
            Log::log($level, "{$module} {$action}: {$message}", $safe);
            ActivityLogsModel::query()->create([
                'request_id' => RequestContext::getRequestId() ?? (app()->runningInConsole() ? 'console' : 'app'),
                'event_sequence' => RequestContext::getRequestId() ? RequestContext::nextSequence() : null,
                'occurred_at' => now(),
                'module' => mb_substr($module, 0, 100),
                'action' => mb_substr($action, 0, 100),
                'type' => self::TYPE,
                'message' => mb_substr($message, 0, 500),
                'new_data' => json_encode($safe),
                'organization_id' => null,
            ]);
        } catch (\Throwable) {
            // the log never breaks what it logs
        }
    }

    /** Numbers, booleans and short codes or ids only: no text, names, amounts in words, keys or bodies. */
    private static function safe(array $context): array
    {
        $out = [];
        foreach ($context as $k => $v) {
            if (is_int($v) || is_float($v) || is_bool($v) || $v === null) {
                $out[$k] = $v;
            } elseif (is_string($v) && preg_match('/^[A-Za-z0-9_.:\-]{1,64}$/', $v)) {
                $out[$k] = $v;
            }
        }

        return $out;
    }
}
