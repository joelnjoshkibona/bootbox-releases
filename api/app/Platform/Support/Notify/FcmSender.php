<?php

namespace App\Platform\Support\Notify;

use App\Modules\Kernel\Users\UserDeviceTokens\UserDeviceTokensModel;
use App\Platform\Support\AppLog;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Sends one notification to a user's Android phones through Firebase Cloud Messaging's HTTP v1 API. The message
 * is data only ({title, body, action_url, notification_id}, all strings): the app's push plugin builds the notification
 * itself, so it arrives whether the app is open or closed, and a tap opens the page action_url names. High priority, and
 * a day to live: an alert that could not be delivered by tomorrow is not worth showing.
 *
 * A phone is switched off only when Firebase says its token is gone (UNREGISTERED, or the token is not valid at all). A
 * slow answer, an overloaded Firebase or our own credentials failing say nothing about the phone, so they keep it.
 */
class FcmSender
{
    private const TTL = '86400s';

    private const CACHE_KEY = 'fcm.access_token';

    /** @var (callable(): ?string)|null a test's stand-in for the Google access token */
    public static $accessToken = null;

    /**
     * @param  iterable<UserDeviceTokensModel>  $tokens  rows with id and token
     * @param  array<string, mixed>  $data
     * @return int how many phones Firebase accepted
     */
    public static function send(iterable $tokens, array $data, int $userId): int
    {
        $projectId = config('firebase.project_id');
        if (! $projectId) {
            AppLog::warning('Push', 'send.unset', 'Native push skipped: FIREBASE_PROJECT_ID is not set', ['user_id' => $userId]);

            return 0;
        }
        $access = self::accessToken();
        if (! $access) {
            return 0;
        }

        $data = array_map(fn ($v) => (string) $v, $data);
        $started = microtime(true);
        $sent = 0;
        $total = 0;
        foreach ($tokens as $row) {
            $total++;
            $response = Http::withToken($access)->timeout(15)->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                'message' => ['token' => $row->token, 'data' => $data, 'android' => ['priority' => 'high', 'ttl' => self::TTL]],
            ]);
            if ($response->successful()) {
                $sent++;

                continue;
            }
            $status = (string) $response->json('error.status');
            $gone = $response->status() === 404 || $status === 'NOT_FOUND' || $status === 'UNREGISTERED'
                || ($status === 'INVALID_ARGUMENT' && str_contains((string) $response->json('error.message'), 'token'));
            if ($gone) {
                UserDeviceTokensModel::where('id', $row->id)->update(['is_active' => false]);
            }
            if (in_array($response->status(), [401, 403], true)) {
                Cache::forget(self::CACHE_KEY); // our credentials were refused: the next send asks for a new access token
            }
            AppLog::warning('Push', 'send.refused', 'Firebase refused a phone', ['user_id' => $userId, 'token_id' => (int) $row->id, 'status' => $response->status(), 'code' => $status ?: 'none', 'switched_off' => $gone]);
        }
        AppLog::info('Push', 'send.done', 'Native push sent', ['user_id' => $userId, 'sent' => $sent, 'phones' => $total, 'ms' => (int) round((microtime(true) - $started) * 1000)]);

        return $sent;
    }

    /** The service account's access token, kept for 50 minutes (Google gives it for an hour). */
    private static function accessToken(): ?string
    {
        if (self::$accessToken) {
            return (self::$accessToken)();
        }

        return Cache::remember(self::CACHE_KEY, 3000, function (): ?string {
            try {
                $file = self::credentialsFile();
                if (! is_file($file)) {
                    AppLog::error('Push', 'credentials.missing', 'The Firebase credentials file is missing');

                    return null;
                }
                $credentials = new ServiceAccountCredentials('https://www.googleapis.com/auth/firebase.messaging', json_decode((string) file_get_contents($file), true));

                return $credentials->fetchAuthToken()['access_token'] ?? null;
            } catch (\Throwable $e) {
                AppLog::error('Push', 'token.failed', 'Firebase gave no access token', AppLog::reason($e));

                return null;
            }
        });
    }

    /** FIREBASE_CREDENTIALS, from the API's own folder when it is not an absolute path. */
    public static function credentialsFile(): string
    {
        $path = (string) config('firebase.credentials_file');

        return str_starts_with($path, '/') ? $path : base_path($path);
    }
}
