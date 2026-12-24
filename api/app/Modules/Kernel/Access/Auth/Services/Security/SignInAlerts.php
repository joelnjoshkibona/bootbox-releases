<?php

namespace App\Modules\Kernel\Access\Auth\Services\Security;

use App\Modules\Kernel\Access\Auth\SignInAlertModel;
use App\Modules\Kernel\Access\Auth\TrustedDeviceModel;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationDispatchService;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\GeoIpService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Emails the user about every sign-in: when, the IP address, where it is, the browser or phone, and whether the device
 * was trusted. The email's two links open a page that asks before acting (a mail scanner opening the links acts on
 * nothing): "Sign this device out" ends that sign-in and forgets its device; "It wasn't me" signs out everywhere,
 * forgets every trusted device and asks for a new password. Sending never fails a sign-in.
 */
class SignInAlerts
{
    public const ACTION = 'auth.signed_in';

    public function __construct(private GeoIpService $geoIp) {}

    public function send(UsersModel $user, ?int $accessTokenId, ?TrustedDeviceModel $device, bool $trusted, string $deviceName): void
    {
        if (! $user->email) {
            return;
        }

        try {
            $ip = (string) request()->ip();
            $token = Str::random(64);
            $alert = SignInAlertModel::query()->create([
                'user_id' => $user->id,
                'token_hash' => SignInAlertModel::hash($token),
                'access_token_id' => $accessTokenId,
                'trusted_device_id' => $device?->id,
                'trusted' => $trusted,
                'ip' => $ip,
                'place' => $this->geoIp->describe($ip),
                'device_name' => $deviceName,
                'signed_in_at' => now(),
                'expires_at' => now()->addDays(SignInAlertModel::LIFETIME_DAYS),
            ]);

            $page = rtrim((string) SettingsModel::getSetting('frontend_url', 'http://localhost:5173'), '/').'/sign-in-alert?token='.$token;
            app(NotificationDispatchService::class)->dispatch($user->id, self::ACTION, [
                'name' => $user->name,
                'app_name' => config('app.name'),
                'when' => $alert->signed_in_at->toIso8601String(),
                'ip' => $ip,
                'place' => $alert->place,
                'device_name' => $deviceName,
                'trusted' => $trusted,
                'sign_out_url' => $page.'&do='.SignInAlertModel::SIGN_OUT,
                'not_me_url' => $page.'&do='.SignInAlertModel::NOT_ME,
            ]);
        } catch (\Throwable $e) {
            Log::warning('The sign-in email for user #'.$user->id.' was not sent: '.$e->getMessage());
        }
    }
}
