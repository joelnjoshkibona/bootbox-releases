<?php

namespace App\Modules\Kernel\Access\Auth\Services\Auth;

use App\Modules\Kernel\Access\Auth\Services\Security\SignInAlerts;
use App\Modules\Kernel\Access\Auth\Services\Security\TwoStepOwed;
use App\Modules\Kernel\Access\Auth\TrustedDeviceModel;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\System\Logs\LoginHistoryModel;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\GeoIpService;
use App\Platform\Support\RequestContext;
use Illuminate\Support\Str;

/**
 * The end of a successful sign-in, shared by the OTP/TOTP confirm step and the trusted-device
 * shortcut: records the login, issues the bearer token and, when asked, a trusted device.
 */
class IssueSessionService
{
    /** how long a "keep me signed in" token lives without use. */
    public const REMEMBER_DAYS = 30;

    /** Token-name suffix marking a "keep me signed in" token, which SlideTokenExpiryMiddleware extends. */
    public const REMEMBER_SUFFIX = ':remember';

    /** @param  TrustedDeviceModel|null  $usedDevice  the trusted device that let this sign-in skip the second step */
    /** @param  string  $method  how they signed in, for the sign-in history: password, or a sign-in method's key */
    public function process(UsersModel $user, bool $remember = true, bool $rememberDevice = false, ?TrustedDeviceModel $usedDevice = null, string $method = 'password'): array
    {
        $user->update(['last_logged_in_at' => now()]);
        $this->recordLoginHistory($user, $method);

        // Bearer token only: the API sets no cookie session, so there is no Auth::login() here.
        $expiresAt = $remember
            ? now()->addDays(self::REMEMBER_DAYS)
            : now()->addMinutes((int) SettingsModel::getSetting('session_lifetime', 120));

        $token = $user->createToken(
            env('APP_NAME').($remember ? self::REMEMBER_SUFFIX : ''),
            // a sign-in method (Google) is both steps: its session never owes an organization the authenticator app
            $method === 'password' ? ['*'] : ['*', TwoStepOwed::BY_METHOD],
            $expiresAt,
        );

        $result = [
            'token' => $token->plainTextToken,
            'token_type' => 'bearer',
            'expires_at' => $expiresAt->toIso8601String(),
        ];

        $device = $usedDevice;
        if ($rememberDevice) {
            [$result['device_token'], $device] = $this->trustDevice($user);
            // the device's own row among the trusted devices, so a phone can mark itself there ("This phone")
            $result['device_id'] = $device->id;
        }

        // Every sign-in is emailed to the user, with links to sign that device out or to say it was not them.
        app(SignInAlerts::class)->send($user, $token->accessToken->id, $device, $usedDevice !== null, $this->deviceName((string) request()->userAgent()));

        $result['user'] = $user->load('status')->toArray();
        $result['open_org'] = $this->openOrganization($user);

        return $result;
    }

    /** a random token for the browser to keep; only its sha256 is stored. Returned once. */
    /** @return array{0: string, 1: TrustedDeviceModel} */
    private function trustDevice(UsersModel $user): array
    {
        $token = Str::random(64);

        $device = TrustedDeviceModel::create([
            'user_id' => $user->id,
            'token_hash' => TrustedDeviceModel::hash($token),
            'device_name' => $this->deviceName((string) request()->userAgent()),
            'ip' => request()->ip(),
            'last_used_at' => now(),
            'expires_at' => now()->addDays(TrustedDeviceModel::LIFETIME_DAYS),
        ]);

        return [$token, $device];
    }

    /** the slug sign-in goes straight to, when the user asked for it and is still a member there. */
    private function openOrganization(UsersModel $user): ?string
    {
        if (! $user->open_last_organization || ! $user->last_organization_id) {
            return null;
        }

        $organization = Organizations::find((int) $user->last_organization_id);

        return $organization && Organizations::isMember($user, $organization->id) ? $organization->slug : null;
    }

    /** "Chrome on Windows": a short label from the user agent. */
    private function deviceName(string $userAgent): string
    {
        $browser = match (true) {
            str_contains($userAgent, 'Edg/') => 'Edge',
            str_contains($userAgent, 'OPR/') || str_contains($userAgent, 'Opera') => 'Opera',
            str_contains($userAgent, 'Firefox/') => 'Firefox',
            str_contains($userAgent, 'Chrome/') || str_contains($userAgent, 'CriOS/') => 'Chrome',
            str_contains($userAgent, 'Safari/') => 'Safari',
            default => 'Browser',
        };

        $system = match (true) {
            str_contains($userAgent, 'Android') => 'Android',
            str_contains($userAgent, 'iPhone') || str_contains($userAgent, 'iPad') => 'iOS',
            str_contains($userAgent, 'Windows') => 'Windows',
            str_contains($userAgent, 'Mac OS X') || str_contains($userAgent, 'Macintosh') => 'macOS',
            str_contains($userAgent, 'Linux') => 'Linux',
            default => null,
        };

        return $system ? "{$browser} on {$system}" : $browser;
    }

    /** Access/reporting only: never let a GeoIP hiccup or logging failure block an actual login. */
    private function recordLoginHistory(UsersModel $user, string $method): void
    {
        try {
            $ip = request()->ip();
            LoginHistoryModel::create([
                'user_id' => $user->id,
                'ip_address' => $ip,
                'country_code' => app(GeoIpService::class)->resolveCountry($ip),
                'user_agent' => request()->userAgent(),
                'method' => $method,
                'occurred_at' => RequestContext::getOccurredAt(),
            ]);
        } catch (\Throwable $e) {
            \Log::warning('Failed to record login history for user #'.$user->id.': '.$e->getMessage());
        }
    }
}
