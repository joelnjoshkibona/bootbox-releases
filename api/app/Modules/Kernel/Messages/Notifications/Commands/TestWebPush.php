<?php

namespace App\Modules\Kernel\Messages\Notifications\Commands;

use App\Modules\Kernel\Users\UserDeviceTokens\UserDeviceTokensModel;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class TestWebPush extends Command
{
    protected $signature = 'webpush:test {userId}';

    protected $description = 'Send a test push notification to all active subscriptions (web + native) for a user';

    public function handle(): void
    {
        $userId = (int) $this->argument('userId');

        $payload = [
            'title' => 'Test Notification',
            'body' => 'Push is working correctly.',
            'action_url' => '/',
            'notification_id' => '0',
        ];

        // ── Web Push subscriptions ──
        $webSubs = UserDeviceTokensModel::where('user_id', $userId)
            ->where('is_active', true)
            ->whereNotNull('endpoint')
            ->get(['id', 'endpoint', 'p256dh', 'auth_key', 'platform']);

        // ── Native FCM tokens ──
        $nativeTokens = UserDeviceTokensModel::where('user_id', $userId)
            ->where('is_active', true)
            ->whereNotNull('token')
            ->whereNull('endpoint')
            ->get(['id', 'token', 'platform']);

        if ($webSubs->isEmpty() && $nativeTokens->isEmpty()) {
            $this->warn("No active push subscriptions found for user #{$userId}.");

            return;
        }

        // ── Send Web Push ──
        if ($webSubs->isNotEmpty()) {
            $this->info("Web Push: {$webSubs->count()} subscription(s)");
            $this->sendWebPush($webSubs, $payload);
        }

        // ── Send Native FCM ──
        if ($nativeTokens->isNotEmpty()) {
            $this->info("Native FCM: {$nativeTokens->count()} token(s)");
            $this->sendFcm($nativeTokens, $payload);
        }
    }

    private function sendWebPush($subscriptions, array $payload): void
    {
        $vapidPublicKey = config('webpush.vapid_public_key');
        $vapidPrivateKey = config('webpush.vapid_private_key');

        if (! $vapidPublicKey || ! $vapidPrivateKey) {
            $this->error('  VAPID_PUBLIC_KEY or VAPID_PRIVATE_KEY is not set in .env');

            return;
        }

        $webPush = new WebPush([
            'VAPID' => [
                'subject' => 'mailto:'.config('mail.from.address', 'admin@example.com'),
                'publicKey' => $vapidPublicKey,
                'privateKey' => $vapidPrivateKey,
            ],
        ]);

        $payloadJson = json_encode($payload);

        foreach ($subscriptions as $sub) {
            $webPush->queueNotification(
                Subscription::create([
                    'endpoint' => $sub->endpoint,
                    'keys' => ['p256dh' => $sub->p256dh, 'auth' => $sub->auth_key],
                ]),
                $payloadJson
            );
        }

        foreach ($webPush->flush() as $report) {
            $endpoint = (string) $report->getRequest()->getUri();
            $short = substr($endpoint, 0, 60).'...';

            if ($report->isSuccess()) {
                $this->info("  ✓ Web: {$short}");
            } else {
                $this->error("  ✗ Web: {$short}");
                $this->line('    Reason: '.$report->getReason());

                if ($report->isSubscriptionExpired()) {
                    UserDeviceTokensModel::where('endpoint', $endpoint)->update(['is_active' => false]);
                    $this->warn('    Subscription marked as inactive.');
                }
            }
        }
    }

    private function sendFcm($tokens, array $payload): void
    {
        $projectId = config('firebase.project_id');
        if (! $projectId) {
            $this->error('  FIREBASE_PROJECT_ID is not set in .env');

            return;
        }

        $credentialsFile = config('firebase.credentials_file');
        if (! file_exists($credentialsFile)) {
            $this->error("  Firebase credentials file not found at: {$credentialsFile}");

            return;
        }

        try {
            $credentials = new ServiceAccountCredentials(
                'https://www.googleapis.com/auth/firebase.messaging',
                json_decode(file_get_contents($credentialsFile), true)
            );
            $token = $credentials->fetchAuthToken();
            $accessToken = $token['access_token'] ?? null;
        } catch (\Throwable $e) {
            $this->error("  Failed to get FCM access token: {$e->getMessage()}");

            return;
        }

        if (! $accessToken) {
            $this->error('  Failed to obtain FCM access token.');

            return;
        }

        foreach ($tokens as $tokenRecord) {
            $short = substr($tokenRecord->token, 0, 30).'...';

            $response = Http::withToken($accessToken)->post(
                "https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send",
                [
                    'message' => [
                        'token' => $tokenRecord->token,
                        'data' => array_map('strval', $payload),
                        'android' => [
                            'priority' => 'high',
                        ],
                    ],
                ]
            );

            if ($response->successful()) {
                $this->info("  ✓ FCM ({$tokenRecord->platform}): {$short}");
            } else {
                $this->error("  ✗ FCM ({$tokenRecord->platform}): {$short}");
                $this->line("    Status: {$response->status()} — {$response->body()}");

                UserDeviceTokensModel::where('id', $tokenRecord->id)->update(['is_active' => false]);
                $this->warn('    Token marked as inactive.');
            }
        }
    }
}
