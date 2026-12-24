<?php

namespace App\Modules\Kernel\Access\Auth\Services\Profile;

use App\Modules\Kernel\Access\Auth\FixedOtp;
use App\Modules\Kernel\Access\Auth\Mail\SignInDetailsChangedMail;
use App\Modules\Kernel\Access\Auth\Services\Auth\LoginIdentifier;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\Sms\SmsGateway;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Tells the address a user had before their email, phone or username changed, so a change they did not make is
 * noticed: the old email by email, the old phone by text (a username change goes to the current email). Used when the
 * user changes them on Profile and when an administrator does in Users. Telling never fails the change.
 */
class SignInDetailsChanges
{
    public function __construct(private SmsGateway $sms) {}

    /** Whether a text can reach a phone: a real SMS driver, or the fixed code of local and e2e. */
    public function canText(): bool
    {
        return config('services.sms.driver') === 'njiwa' || FixedOtp::enabled();
    }

    /** @param  array<string, string|null>  $before  the user's email, phone and username before the change */
    public function tell(UsersModel $user, array $before, bool $byAdmin): void
    {
        foreach (['email', 'phone', 'username'] as $field) {
            $old = $before[$field] ?? null;
            $new = $user->{$field};
            if (! array_key_exists($field, $before) || $old === $new) {
                continue;
            }

            try {
                $shown = match ($field) {
                    'email' => LoginIdentifier::maskEmail($new) ?? '–',
                    'phone' => $new ? mb_substr($new, 0, 4).'•••'.mb_substr($new, -2) : '–',
                    default => (string) $new,
                };
                $data = ['name' => $user->name, 'app_name' => config('app.name'), 'field' => $field, 'new' => $shown, 'by_admin' => $byAdmin];

                if ($field === 'phone') {
                    if ($old && $this->canText()) {
                        $this->sms->send($old, __('mail.changed.sms', ['app' => config('app.name'), 'new' => $shown]), 'phone-changed-'.$user->id.'-'.now()->timestamp);
                    }

                    continue;
                }

                // An email change tells the old email; a username change tells the current one.
                $to = $field === 'email' ? $old : $user->email;
                if ($to) {
                    Mail::to($to)->queue(new SignInDetailsChangedMail($data));
                }
            } catch (\Throwable $e) {
                Log::warning("Telling user #{$user->id} that their {$field} changed failed: ".$e->getMessage());
            }
        }
    }
}
