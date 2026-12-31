<?php

namespace App\Modules\Kernel\System\Logs;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\System\Logs\Services\ActivityLogsViewService;
use App\Modules\Kernel\System\Logs\Services\AppErrorsCreateService;
use App\Modules\Kernel\System\Logs\Services\ErrorLogsListService;
use App\Modules\Kernel\System\Logs\Services\ErrorLogsViewService;
use App\Modules\Kernel\System\Logs\Services\LogArchivesListService;
use App\Modules\Kernel\System\Logs\Services\LogsListService;
use App\Modules\Kernel\System\Logs\Services\RequestLogsListService;
use App\Modules\Kernel\System\Logs\Services\RequestLogsViewService;
use App\Modules\Kernel\System\Logs\Services\RequestTimelineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LogsController extends Controller
{
    /**
     * List activity (audit) logs
     */
    public function listActivityLogs(Request $request): JsonResponse
    {
        $result = app(LogsListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /**
     * View specific activity log details
     */
    public function viewActivityLog(string $uuid): JsonResponse
    {
        $result = app(ActivityLogsViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    /**
     * An error the phone app reports (before sign-in too)
     */
    public function createAppError(Request $request): JsonResponse
    {
        // it goes to the error log; its lines are not kept a second time in the request log
        $request->attributes->set('_skip_request_log', true);
        $result = app(AppErrorsCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /**
     * List error logs
     */
    public function listErrorLogs(Request $request): JsonResponse
    {
        $result = app(ErrorLogsListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /**
     * View specific error log details
     */
    public function viewErrorLog(string $uuid): JsonResponse
    {
        $result = app(ErrorLogsViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    /**
     * List request logs
     */
    public function listRequestLogs(Request $request): JsonResponse
    {
        $result = app(RequestLogsListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /**
     * View specific request log details
     */
    public function viewRequestLog(string $uuid): JsonResponse
    {
        $result = app(RequestLogsViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    /**
     * List the archive files
     */
    public function listArchives(Request $request): JsonResponse
    {
        $result = app(LogArchivesListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /**
     * Download an archive file
     */
    public function downloadArchive(string $uuid): StreamedResponse
    {
        $archive = LogArchivesModel::query()->where('uuid', $uuid)->firstOrFail();
        $disk = Storage::disk($archive->disk);
        abort_unless($disk->exists($archive->path), 410, __('This file is no longer there.'));

        return $disk->download($archive->path, basename($archive->path), ['Content-Type' => 'application/gzip']);
    }

    /**
     * Get request timeline - unified chronological view of all events for a request_id
     */
    public function getTimeline(string $requestId): JsonResponse
    {
        $result = app(RequestTimelineService::class)->execute(['request_id' => $requestId]);

        return response()->json($result, $result['code']);
    }

    /**
     * Server-Sent Events tail of storage/logs/laravel.log. Not the browser's
     * native EventSource -- it can't send an Authorization header, and this
     * app is bearer-token-only -- so the frontend reads this via fetch() +
     * ReadableStream instead. See docs/module-patterns.md.
     */
    public function streamLog(): StreamedResponse
    {
        return response()->stream(function () {
            $path = storage_path('logs/laravel.log');
            $lastSize = @filesize($path) ?: 0;
            $start = time();

            // 15-minute session cap so a forgotten open tab doesn't hold a
            // PHP-FPM/worker process forever; the frontend auto-reconnects.
            while (! connection_aborted() && (time() - $start) < 900) {
                clearstatcache(true, $path);
                $size = @filesize($path) ?: 0;

                if ($size > $lastSize) {
                    $handle = @fopen($path, 'r');
                    if ($handle) {
                        fseek($handle, $lastSize);
                        $chunk = fread($handle, $size - $lastSize);
                        fclose($handle);
                        echo 'data: '.json_encode(['chunk' => $chunk])."\n\n";
                    }
                    $lastSize = $size;
                } else {
                    if ($size < $lastSize) {
                        // Log file was rotated/truncated -- start over from 0.
                        $lastSize = 0;
                    }
                    // SSE comment line (ignored by every reader) -- without a
                    // write on every tick, connection_aborted() never notices
                    // a client that dropped without the log growing, so the
                    // worker sits here until the 15-minute cap instead of
                    // freeing up within a second or two. Confirmed live: with
                    // no heartbeat, php artisan serve's single worker stayed
                    // wedged on a disconnected client for the rest of the cap.
                    echo ": heartbeat\n\n";
                }

                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                @flush();

                usleep(1_000_000);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}
