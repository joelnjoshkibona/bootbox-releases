<?php

namespace App\Modules\Kernel\Access\Auth\Services\Security;

use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** A change to how the user signs in asks for their password again, so an unattended signed-in browser cannot make it. */
trait ChecksPassword
{
    protected function checkPassword(UsersModel $user, string $password): void
    {
        if (! Hash::check($password, (string) $user->password)) {
            throw ValidationException::withMessages(['password' => [__('That password is not right.')]]);
        }
    }
}
