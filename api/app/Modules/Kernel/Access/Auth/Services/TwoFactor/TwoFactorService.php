<?php

namespace App\Modules\Kernel\Access\Auth\Services\TwoFactor;

use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Cache;
use PragmaRX\Google2FA\Google2FA;

/**
 * The authenticator-app second step: checks a code or a recovery code for a user who has set an app up, and checks the
 * first code while an app is being set up. Setting up and turning off are the Security services beside it.
 */
class TwoFactorService
{
    /** Accept the previous and next 30-second window as well, for clock drift. */
    private const WINDOW = 1;

    public function verify(UsersModel $user, string $code): bool
    {
        if (! $user->hasTwoFactor() || ! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $key = "totp_last_step:{$user->id}";
        $timestamp = (new Google2FA)->verifyKeyNewer(
            $user->two_factor_secret,
            $code,
            (int) Cache::get($key, 0), // 0, not null: only then does it return the matched time step
            self::WINDOW,
        );

        if ($timestamp === false || $timestamp === true) {
            return false;
        }

        // A code can be used once: remember the time step it matched, so it cannot be replayed.
        Cache::put($key, $timestamp, now()->addMinutes(5));

        return true;
    }

    /** The first code from an app being set up: the secret is saved but not confirmed yet. */
    public function verifyPending(UsersModel $user, string $code): bool
    {
        if ($user->two_factor_secret === null || ! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        return (new Google2FA)->verifyKey($user->two_factor_secret, $code, self::WINDOW);
    }

    /** Eight one-time recovery codes (xxxx-xxxx), for when the phone with the app is not at hand. */
    public function newRecoveryCodes(): array
    {
        return array_map(fn () => strtolower(bin2hex(random_bytes(2)).'-'.bin2hex(random_bytes(2))), range(1, 8));
    }

    /** A recovery code (xxxx-xxxx) works once: it is removed from the user's list when it matches. */
    public function verifyRecoveryCode(UsersModel $user, string $code): bool
    {
        if (! $user->hasTwoFactor()) {
            return false;
        }

        $code = strtolower(trim($code));
        $codes = $user->two_factor_recovery_codes ?? [];

        foreach ($codes as $index => $stored) {
            if (hash_equals(strtolower((string) $stored), $code)) {
                unset($codes[$index]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

                return true;
            }
        }

        return false;
    }
}
