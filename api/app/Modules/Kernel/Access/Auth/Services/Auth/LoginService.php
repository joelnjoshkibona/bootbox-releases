<?php

namespace App\Modules\Kernel\Access\Auth\Services\Auth;

use App\Modules\Kernel\Access\Auth\TrustedDeviceModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginService
{
    /**
     * A hash no password matches, checked when nobody has the name given, so that answer takes as long as a wrong
     * password. Kept: making one for each request would take twice as long, which tells the two apart again.
     */
    private function dummyHash(): string
    {
        return Cache::rememberForever('login_dummy_hash:'.config('hashing.bcrypt.rounds', 12), fn () => Hash::make(Str::random(40)));
    }

    public function execute(array $data)
    {
        DB::beginTransaction();
        try {
            $validData = $this->validateData($data);
            $result = $this->process($validData);
            DB::commit();

            return $result;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    protected function validateData(array $data): array
    {
        // 'username' is the sign-in identifier: an email, a phone number or a username.
        return validator($data, [
            'username' => 'required|string',
            'password' => 'required|string',
            'remember' => 'nullable|boolean',
            'device_token' => 'nullable|string|max:200',
            // the sign-in form's fields other modules add (the web's extendModule('Auth', { signIn })), checked by checkExtra()
            'extra' => 'nullable|array|max:20',
            'extra.*' => 'nullable|string|max:500',
        ])->validate();
    }

    /**
     * What a product checks of the sign-in form's added fields, once the password is right: a product binds its own
     * subclass of this service and throws a ValidationException (keyed by the field) to refuse. The platform checks
     * nothing.
     *
     * @param  array<string, string|null>  $extra
     */
    protected function checkExtra(UsersModel $user, array $extra): void {}

    public function process(array $data): array
    {
        $user = LoginIdentifier::findUser($data['username']);

        $invalid = ValidationException::withMessages([
            'username' => [__('The provided credentials are incorrect.')],
        ]);

        $attemptsKey = 'login_failures:'.($user ? "user:{$user->id}" : 'id:'.sha1(mb_strtolower(trim($data['username']))));
        $maxAttempts = max(1, (int) SettingsModel::getSetting('max_login_attempts', 5));
        $lockoutMinutes = max(1, (int) SettingsModel::getSetting('lockout_duration', 15));

        if ((int) Cache::get($attemptsKey, 0) >= $maxAttempts) {
            throw $this->failure(__('Too many failed attempts. Try again later.'), 0, $lockoutMinutes, true);
        }

        if (! $user) {
            Hash::check($data['password'], $this->dummyHash());
            throw $this->failedAttempt($attemptsKey, $maxAttempts, $lockoutMinutes);
        }

        if (! Hash::check($data['password'], $user->password)) {
            throw $this->failedAttempt($attemptsKey, $maxAttempts, $lockoutMinutes);
        }

        if ((int) $user->status_id != StatusesModel::ACTIVE) {
            throw $invalid;
        }

        $this->checkExtra($user, $data['extra'] ?? []);

        Cache::forget($attemptsKey);

        $remember = (bool) ($data['remember'] ?? true);

        // a valid trusted-device token skips the second step.
        if (! empty($data['device_token']) && ($device = $this->trustedDevice($user, $data['device_token']))) {
            return ['next' => 'done'] + app(IssueSessionService::class)->process($user, $remember, false, $device);
        }

        // Issue a short-lived login attempt token tied to this identifier.
        // ResendOtpService and ConfirmOtpService require it on the public endpoints,
        // preventing an attacker from invalidating a victim's OTP via resend.
        $loginToken = Str::uuid()->toString();
        $next = $user->hasTwoFactor() ? 'totp' : 'email_otp';
        Cache::put("login_attempt:{$loginToken}", [
            'identifier' => $data['username'],
            'user_id' => $user->id,
            'next' => $next,
            'remember' => $remember,
        ], now()->addMinutes(10));

        // a user with TOTP confirmed gets the authenticator step and no email.
        if ($next === 'totp') {
            return ['next' => 'totp', 'login_token' => $loginToken];
        }

        $otpResult = app(ResendOtpService::class)->process([
            'channel' => 'email',
            'type' => 'login',
            'identifier' => $data['username'],
            'recovery_identifier' => $user->email,
            'user_id' => $user->id,
        ]);

        return array_merge($otpResult, [
            'next' => 'email_otp',
            'login_token' => $loginToken,
            'masked_email' => LoginIdentifier::maskEmail($user->email),
        ]);
    }

    private function trustedDevice(UsersModel $user, string $token): ?TrustedDeviceModel
    {
        $device = TrustedDeviceModel::query()
            ->where('user_id', $user->id)
            ->where('token_hash', TrustedDeviceModel::hash($token))
            ->where('expires_at', '>', now())
            ->first();

        if (! $device) {
            return null;
        }

        $device->update(['last_used_at' => now()]);

        return $device;
    }

    /** Counts a wrong password; the lock lasts lockout_duration minutes after the last failure. */
    private function failedAttempt(string $key, int $max, int $lockoutMinutes): ValidationException
    {
        $count = (int) Cache::get($key, 0) + 1;
        Cache::put($key, $count, now()->addMinutes($lockoutMinutes));

        if ($count >= $max) {
            return $this->failure(__('Too many failed attempts. Try again later.'), 0, $lockoutMinutes, true);
        }

        return $this->failure(__('The provided credentials are incorrect.'), $max - $count, $lockoutMinutes, false);
    }

    /** A 422 whose body also carries attempts_left and lockout_minutes, so the UI can say "4 tries left before a 15-minute lock". */
    private function failure(string $message, int $attemptsLeft, int $lockoutMinutes, bool $locked): ValidationException
    {
        $errors = ['username' => [$message]];

        return (new ValidationException(validator([], []), response()->json([
            'message' => $message,
            'errors' => $errors,
            'attempts_left' => $attemptsLeft,
            'lockout_minutes' => $lockoutMinutes,
            'locked' => $locked,
        ], 422)))->errorBag('default');
    }
}
