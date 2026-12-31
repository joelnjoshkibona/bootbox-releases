<?php

namespace App\Modules\Kernel\Access\Auth\Services\Auth;

use App\Modules\Kernel\Access\Auth\Services\Password\PasswordPolicy;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\DB;

class ForgotPasswordService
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
            'channel' => 'required|in:email,phone',
            'recovery_identifier' => 'required|string',
        ])->validate();
    }

    public function process(array $data): array
    {
        $genericResponse = [
            'message' => __($data['channel'] === 'email' ? 'If an account matches, a code has been sent to your email.' : 'If an account matches, a code has been sent to your phone.'),
            'expires_at' => now()->addMinutes(5),
            // the reset screen shows the password rule before the new password is sent; the same for every answer
            'code_length' => 6,
            'password_min_length' => app(PasswordPolicy::class)->minLength(),
        ];

        $user = UsersModel::query()->where('email', $data['recovery_identifier'])
            ->orWhere('phone', $data['recovery_identifier'])
            ->first();

        if (! $user || (int) $user->status_id !== (int) StatusesModel::ACTIVE) {
            return $genericResponse;
        }

        app(ResendOtpService::class)->process([
            'identifier' => $user['username'],
            'recovery_identifier' => $data['recovery_identifier'],
            'type' => 'reset_password',
            'channel' => $data['channel'],
        ]);

        return $genericResponse;
    }
}
