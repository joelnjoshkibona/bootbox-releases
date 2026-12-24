<?php

namespace App\Modules\Core\Users\UserInvitations\Services;

use App\Modules\Kernel\Users\Users\UsersModel;

/**
 * where an invited user's codes go. Email when they have one; SMS when they were invited by phone and an SMS
 * sender is configured; otherwise none, because the admin handed the link over in user and that link is the
 * proof, so no code is asked for.
 */
class InvitationContact
{
    public const EMAIL = 'email';

    public const SMS = 'sms';

    public const NONE = 'none';

    public static function channel(UsersModel $user): string
    {
        if ($user->email) {
            return self::EMAIL;
        }

        return $user->phone && config('services.sms.driver') === 'njiwa' ? self::SMS : self::NONE;
    }

    /** a•••@domain for an email; the first four and last two characters of a phone number. */
    public static function masked(UsersModel $user): ?string
    {
        if ($user->email) {
            [$name, $domain] = array_pad(explode('@', (string) $user->email, 2), 2, '');

            return mb_substr($name, 0, 1).'•••@'.$domain;
        }
        $phone = (string) $user->phone;

        return $phone === '' ? null : (mb_strlen($phone) > 6 ? mb_substr($phone, 0, 4).'•••'.mb_substr($phone, -2) : $phone);
    }
}
