<?php

namespace App\Modules\Kernel\Access\Auth\Services\Auth;

use App\Modules\Kernel\Access\Auth\OTPModel;
use App\Modules\Kernel\Access\Auth\Services\TwoFactor\TwoFactorService;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ConfirmOtpService
{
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
        $data['type'] ??= 'login';

        $validated = validator($data, [
            'login_token' => 'required_if:type,login|nullable|string',
            'identifier' => 'required_if:type,reset_password|nullable|string',
            // The 6-digit emailed code or authenticator code, or (TOTP users) a recovery code.
            'code' => 'required_without:recovery_code|nullable|string|size:6',
            'recovery_code' => 'nullable|string|max:20',
            'remember_device' => 'nullable|boolean',
            'type' => 'required|in:login,reset_password',
        ])->validate();

        if ($validated['type'] === 'login') {
            $cached = Cache::get("login_attempt:{$validated['login_token']}");
            if (! $cached || (isset($validated['identifier']) && $cached['identifier'] !== $validated['identifier'])) {
                throw ValidationException::withMessages([
                    'login_token' => [__('Invalid or expired login session. Please start over.')],
                ]);
            }
        }

        return $validated;
    }

    public function process(array $data): array
    {
        if ($data['type'] === 'login') {
            return $this->confirmLogin($data);
        }

        return $this->confirmPasswordReset($data);
    }

    /** the second sign-in step: the authenticator (or a recovery code) for TOTP users, the emailed OTP for everyone else. */
    private function confirmLogin(array $data): array
    {
        $cached = Cache::get("login_attempt:{$data['login_token']}");
        $user = UsersModel::query()->find($cached['user_id'] ?? null);

        // switched off since the password was typed: the sign-in they started is over
        if (! $user || (int) $user->status_id !== (int) StatusesModel::ACTIVE) {
            throw ValidationException::withMessages([
                'login_token' => [__('Invalid or expired login session. Please start over.')],
            ]);
        }

        if (($cached['next'] ?? 'email_otp') === 'totp') {
            $this->verifyTwoFactor($user, $data);
        } else {
            $this->verifyEmailOtp($user, $data, 'login');
        }

        // Consume the login attempt token so it cannot be reused.
        Cache::forget("login_attempt:{$data['login_token']}");

        return app(IssueSessionService::class)->process(
            $user,
            (bool) ($cached['remember'] ?? true),
            (bool) ($data['remember_device'] ?? false),
        );
    }

    private function verifyTwoFactor(UsersModel $user, array $data): void
    {
        $twoFactor = app(TwoFactorService::class);

        if (! empty($data['recovery_code'])) {
            if (! $twoFactor->verifyRecoveryCode($user, $data['recovery_code'])) {
                throw ValidationException::withMessages([
                    'recovery_code' => [__('The recovery code is invalid or has already been used.')],
                ]);
            }

            return;
        }

        if (! $twoFactor->verify($user, (string) ($data['code'] ?? ''))) {
            throw ValidationException::withMessages([
                'code' => [__('The code is invalid or has expired.')],
            ]);
        }
    }

    private function verifyEmailOtp(UsersModel $user, array $data, string $type): void
    {
        // Fetch the latest unused OTP then verify via Hash::check —
        // codes are stored hashed so direct WHERE equality is not possible.
        $otp = OTPModel::query()->where('user_id', $user->id)
            ->where('type', $type)
            ->where('used_at', null)
            ->orderBy('created_at', 'desc')
            ->first();

        if (! $otp || empty($data['code']) || $otp->isExpired() || ! Hash::check($data['code'], $otp->code)) {
            throw ValidationException::withMessages([
                'code' => [__('The OTP is invalid or has expired.')],
            ]);
        }

        $otp->markAsUsed();
    }

    private function confirmPasswordReset(array $data): array
    {
        // Must accept the same identifier shapes LoginService does (username, email or phone).
        $user = LoginIdentifier::findUser($data['identifier']);

        if (! $user) {
            throw ValidationException::withMessages([
                'identifier' => [__('We could not find a user with that username.')],
            ]);
        }

        $this->verifyEmailOtp($user, $data, 'reset_password');

        return ['verified' => true];
    }
}
