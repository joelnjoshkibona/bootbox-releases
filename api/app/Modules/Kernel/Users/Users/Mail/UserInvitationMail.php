<?php

namespace App\Modules\Kernel\Users\Users\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * The invitation to join an organization. Like the form invitation it goes straight to the address, never
 * through the notification pipeline, whose rows would keep the raw token in the link; the queued payload is encrypted
 * for the same reason. Strings are in lang/{en,sw}/user_invitation.php.
 */
class UserInvitationMail extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $link,
        public string $organizationName,
        public ?string $inviterName = null,
    ) {}

    public function build(): self
    {
        return $this->subject(__('user_invitation.subject', ['org' => $this->organizationName]))
            ->view('users::emails.user-invitation')
            ->text('users::texts.user-invitation');
    }
}
