<?php

namespace App\Modules\Kernel\Access\Auth\Services\Auth;

use App\Modules\Kernel\Users\Users\UsersModel;

/** sign-in accepts an email, a phone number (E.164) or a username. */
class LoginIdentifier
{
    /**
     * Strip spaces, dashes, dots and brackets, then to E.164: "+..." stays, "0XXXXXXXXX" and
     * "255XXXXXXXXX" become +255XXXXXXXXX (Tanzania). Null when the input is not a phone number.
     */
    public static function normalizePhone(string $input): ?string
    {
        $phone = preg_replace('/[\s\-().]/', '', trim($input));

        if (preg_match('/^\+\d{8,15}$/', $phone)) {
            return $phone;
        }

        if (preg_match('/^0(\d{9})$/', $phone, $m) || preg_match('/^255(\d{9})$/', $phone, $m)) {
            return '+255'.$m[1];
        }

        return null;
    }

    public static function findUser(string $input): ?UsersModel
    {
        $input = trim($input);
        $phone = static::normalizePhone($input);

        return UsersModel::query()
            ->where(function ($query) use ($input, $phone) {
                $query->where('username', $input)->orWhere('email', $input);

                if ($phone !== null) {
                    $query->orWhere('phone', $phone);
                }
            })
            ->first();
    }

    /** a•••@kilima.example */
    public static function maskEmail(?string $email): ?string
    {
        if (! $email || ! str_contains($email, '@')) {
            return null;
        }

        [$local, $domain] = explode('@', $email, 2);

        return mb_substr($local, 0, 1).'•••@'.$domain;
    }
}
