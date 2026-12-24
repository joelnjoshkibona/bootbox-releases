<?php

namespace App\Local\Debug;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * DEBUG BUILDS ONLY. Starts the read-only database viewer (the devserver plugin, Kotlin) and answers the code
 * the browser must type and the addresses it can reach. This folder is left out of a release bundle
 * (config/nativephp.php) and its route exists only when APP_DEBUG is true (AppServiceProvider).
 */
class DatabaseViewerController extends Controller
{
    public const PORT = 8765;

    public function start(): JsonResponse
    {
        abort_unless(config('app.debug') === true, 404);
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        $db = (string) config('database.connections.sqlite.database');
        $answer = function_exists('nativephp_call')
            ? json_decode((string) nativephp_call('DevServer.Start', json_encode(['db' => $db, 'code' => $code, 'port' => self::PORT])), true)
            : null;
        if (is_array($answer) && isset($answer['error'])) {
            return response()->json(['message' => (string) $answer['error']], 503);
        }

        $answer = is_array($answer) ? ($answer['data'] ?? $answer) : [];

        return response()->json(['data' => [
            'running' => isset($answer['port']), // false outside the app (a browser, a test): no phone listens
            'code' => $code,
            'port' => self::PORT,
            'addresses' => $answer['addresses'] ?? [],
            'adb' => 'adb forward tcp:'.self::PORT.' tcp:'.self::PORT,
            'database' => $db,
        ]]);
    }

    public function stop(): JsonResponse
    {
        abort_unless(config('app.debug') === true, 404);
        if (function_exists('nativephp_call')) {
            nativephp_call('DevServer.Stop', '{}');
        }

        return response()->json(['data' => ['running' => false]]);
    }
}
