<?php

namespace App\Modules\Kernel\Access\Auth\Services\Profile;

use App\Modules\Kernel\Access\Auth\Services\Password\PasswordPolicy;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class ChangePasswordService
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
            'current_password' => 'required|string',
            'password' => ['required', 'confirmed', app(PasswordPolicy::class)->rule()],
        ])->validate();
    }

    public function process(array $data): array
    {
        $user = Auth::user();

        if (! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => [__('The provided password is incorrect.')],
            ]);
        }

        $user->update([
            'password' => Hash::make($data['password']),
            'password_set_at' => now(),
        ]);

        // A new password ends every other session: whoever knew the old one is signed out everywhere but here.
        $current = $user->currentAccessToken();
        $user->tokens()->when($current && $current->getKey(), fn ($q) => $q->whereKeyNot($current->getKey()))->delete();

        return ['success' => true];
    }
}
