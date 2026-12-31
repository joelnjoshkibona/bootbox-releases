<?php

namespace App\Modules\Kernel\Access\Auth\Services\Auth;

use App\Modules\Kernel\Access\Auth\OTPModel;
use App\Modules\Kernel\Access\Auth\Services\Password\PasswordPolicy;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ResetPasswordService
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
        return validator($data, [
            'recovery_identifier' => 'required|string',
            'code' => 'required|string|size:6',
            'password' => ['required', 'confirmed', app(PasswordPolicy::class)->rule()],
        ])->validate();
    }

    public function process(array $data): array
    {
        $user = UsersModel::query()->where('email', $data['recovery_identifier'])
            ->orWhere('phone', $data['recovery_identifier'])
            ->first();

        if (! $user || (int) $user->status_id !== (int) StatusesModel::ACTIVE) {
            throw ValidationException::withMessages([
                'code' => [__('The OTP is invalid or has expired.')],
            ]);
        }

        $otp = OTPModel::where('user_id', $user->id)
            ->where('type', 'reset_password')
            ->where('used_at', null)
            ->orderBy('created_at', 'desc')
            ->first();

        if (! $otp || $otp->isExpired() || ! Hash::check($data['code'], $otp->code)) {
            throw ValidationException::withMessages([
                'code' => [__('The OTP is invalid or has expired.')],
            ]);
        }

        $user->update([
            'password' => Hash::make($data['password']),
            'password_set_at' => now(),
        ]);

        $otp->markAsUsed();
        // A forgotten password set again ends every session the old one had opened.
        $user->tokens()->delete();

        return ['success' => true];
    }
}
