<?php

namespace App\Modules\Kernel\Access\Auth\Services\Auth;

use App\Modules\Kernel\Access\Auth\FixedOtp;
use App\Modules\Kernel\Access\Auth\OTPModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationDispatchService;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ResendOtpService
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
        // A sign-in's "Resend code" sends only its login_token (the web and phone apps): the sign-in already names the
        // account, so type, channel and identifier default from it instead of failing validation.
        if (! empty($data['login_token'])) {
            $data['type'] ??= 'login';
            $data['channel'] ??= 'email';
        }
        $validated = validator($data, [
            'login_token' => 'required_if:type,login|nullable|string',
            'channel' => 'required|in:email,phone',
            'type' => 'required|in:login,reset_password',
            'identifier' => 'required_unless:type,login|nullable|string',
            // A login resend is resolved from the login_token, so the client never needs the (masked) email.
            'recovery_identifier' => 'required_unless:type,login|nullable|string',
        ])->validate();

        // For login OTP resends, verify the token was issued by our login endpoint
        // for this exact identifier — blocks unauthenticated resend harassment.
        if ($validated['type'] === 'login') {
            $cached = Cache::get("login_attempt:{$validated['login_token']}");
            if (! $cached || (($validated['identifier'] ?? null) !== null && $cached['identifier'] !== $validated['identifier'])) {
                throw ValidationException::withMessages([
                    'login_token' => [__('Invalid or expired login session. Please start over.')],
                ]);
            }

            $validated['user_id'] = $cached['user_id'] ?? null;
            $validated['skip_send'] = ($cached['next'] ?? 'email_otp') === 'totp';
        }

        return $validated;
    }

    public function process(array $data): array
    {
        $genericResponse = [
            'message' => __($data['channel'] === 'email' ? 'If an account matches, a code has been sent to your email.' : 'If an account matches, a code has been sent to your phone.'),
            'expires_at' => now()->addMinutes(5),
        ];

        // a TOTP user's second step is the authenticator, so no email goes out.
        if (! empty($data['skip_send'])) {
            return $genericResponse;
        }

        $user = ! empty($data['user_id'])
            ? UsersModel::find($data['user_id'])
            : UsersModel::where('username', $data['identifier'])
                ->orWhere('phone', $data['recovery_identifier'])
                ->orWhere('email', $data['recovery_identifier'])
                ->first();

        if (! $user || (int) $user->status_id !== (int) StatusesModel::ACTIVE) {
            return $genericResponse;
        }

        // Invalidate previous OTPs
        OTPModel::where('user_id', $user->id)
            ->where('type', $data['type'])
            ->update(['used_at' => now()]);

        // 123456 in local and e2e (FixedOtp), random everywhere else.
        $otp_code = FixedOtp::code();
        $otp_display = sprintf('%06d', $otp_code);

        // Store a hash — the plain code is never written to the database.
        OTPModel::create([
            'id' => Str::uuid(),
            'user_id' => $user->id,
            'code' => Hash::make($otp_display),
            'type' => $data['type'],
            'channel' => $data['channel'],
            'expires_at' => now()->addMinutes(5),
        ]);

        $action = $data['type'] == 'login' ? 'Login' : 'Forgot Password';
        // Send OTP via notification system
        app(NotificationDispatchService::class)->dispatch($user->id, 'auth.otp_sent', [
            'code' => $otp_display,
            'action_type' => $action,
            'user_name' => $user->name,
            'app_name' => config('app.name'),
        ]);

        return [
            'message' => $genericResponse['message'],
            'expires_at' => now()->addMinutes(5),
        ];
    }
}
