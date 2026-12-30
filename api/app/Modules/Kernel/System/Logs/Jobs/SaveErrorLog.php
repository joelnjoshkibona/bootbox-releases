<?php

namespace App\Modules\Kernel\System\Logs\Jobs;

use App\Modules\Kernel\Messages\Notifications\Services\NotificationDispatchService;
use App\Modules\Kernel\System\Logs\ErrorLogsModel;
use App\Modules\Kernel\System\Queue\BaseQueueJob;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

class SaveErrorLog extends BaseQueueJob
{
    protected string $queueJobTypeKey = 'log.error';

    private const NOTIF_DEDUP_TTL = 3600; // seconds — deduplicate identical errors within this window

    private const NOTIF_GLOBAL_CAP = 10;  // max distinct error notifications per decay window

    private const NOTIF_GLOBAL_DECAY = 3600; // global rate-limit decay window in seconds

    public function __construct(protected array $data)
    {
        $this->afterCommit = false; // a log needs no saved record, and a save that fails must keep its entry
    }

    public function execute(): void
    {
        ErrorLogsModel::query()->create($this->data);

        try {
            $adminUser = UsersModel::find(UsersModel::DEVELOPER);
            if (! $adminUser) {
                return;
            }

            $ctx = [];
            if (! empty($this->data['context'])) {
                $decoded = is_array($this->data['context']) ? $this->data['context'] : json_decode($this->data['context'], true);
                if (is_array($decoded)) {
                    $ctx = $decoded;
                }
            }

            $stackTrace = $this->data['stack_trace'] ?? '';
            $stackLines = preg_split('/\R/', (string) $stackTrace) ?: [];
            $stackPreview = implode("\n", array_slice($stackLines, 0, 20));
            if (count($stackLines) > 20) {
                $stackPreview .= "\n... (".(count($stackLines) - 20).' more frames)';
            }

            $previous = $ctx['previous_exceptions'] ?? [];
            $previousText = empty($previous) ? 'None' : implode("\n", array_map(fn ($l) => '• '.$l, $previous));

            $formatKv = static function ($data): string {
                if (empty($data)) {
                    return 'None';
                }
                if (isset($data['_truncated'])) {
                    return '[truncated '.$data['_size'].' bytes]'."\n".($data['preview'] ?? '');
                }
                $lines = [];
                foreach ((array) $data as $k => $v) {
                    $val = is_scalar($v) ? (string) $v : json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    $lines[] = $k.': '.$val;
                }

                return implode("\n", $lines);
            };

            $headersText = $formatKv($ctx['headers'] ?? []);
            $queryText = $formatKv($ctx['query'] ?? []);
            $bodyText = $formatKv($ctx['body'] ?? []);

            // --- error notification throttle ---
            $fingerprintKey = 'error_notif:'.sha1(
                ($ctx['exception_class'] ?? 'unknown').':'.
                ($ctx['file'] ?? '').':'.
                ($ctx['line'] ?? '')
            );

            // Cache::add is atomic (INSERT IGNORE on the database driver) — no TOCTOU race
            // between checking existence and setting the key, unlike Cache::has + Cache::put.
            if (! Cache::add($fingerprintKey, 1, now()->addSeconds(self::NOTIF_DEDUP_TTL))) {
                return;
            }

            if (RateLimiter::tooManyAttempts('error-notifications-global', self::NOTIF_GLOBAL_CAP)) {
                return;
            }
            RateLimiter::hit('error-notifications-global', self::NOTIF_GLOBAL_DECAY);
            // --- end throttle ---

            app(NotificationDispatchService::class)->dispatch(
                $adminUser->id,
                'system.error_occurred',
                [
                    'error_class' => $ctx['exception_class'] ?? 'Exception',
                    'error_message' => $this->data['message'] ?? 'Unknown error',
                    'error_file' => $ctx['file'] ?? 'N/A',
                    'error_line' => (string) ($ctx['line'] ?? 'N/A'),
                    'error_code' => (string) ($ctx['code'] ?? '0'),
                    'error_url' => $ctx['url'] ?? 'N/A',
                    'error_method' => $ctx['method'] ?? 'N/A',
                    'error_ip' => $ctx['ip'] ?? 'N/A',
                    'error_user_agent' => $ctx['user_agent'] ?? 'N/A',
                    'error_user_id' => (string) ($ctx['user_id'] ?? 'guest'),
                    'error_request_id' => $this->data['request_id'] ?? 'N/A',
                    'error_environment' => $ctx['environment'] ?? config('app.env'),
                    'error_stack' => $stackPreview ?: 'No stack trace available',
                    'error_previous' => $previousText,
                    'error_headers' => $headersText,
                    'error_query' => $queryText,
                    'error_body' => $bodyText,
                    'error_time' => now()->toDateTimeString(),
                    'app_name' => config('app.name'),
                ]
            );
        } catch (\Throwable $e) {
            \Log::error('Failed to send error notification: '.$e->getMessage());
        }
    }

    public function getDispatchData(): array
    {
        return ['data' => $this->data];
    }

    public function getRunPayload(): ?array
    {
        // Full data forwarded. Key fields for dashboard: message, module, file, line.
        return $this->data;
    }
}
