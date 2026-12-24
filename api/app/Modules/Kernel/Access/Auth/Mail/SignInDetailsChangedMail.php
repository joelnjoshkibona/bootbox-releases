<?php

namespace App\Modules\Kernel\Access\Auth\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Sent to the address a user had before their email, phone or username changed (SignInDetailsChanges), so a change
 * they did not make is noticed. `field` is email, phone or username; `new` is the new value, masked for an address.
 */
class SignInDetailsChangedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public array $data) {}

    public function build(): self
    {
        $app = $this->data['app_name'] ?? config('app.name');

        return $this->subject(__('mail.changed.heading').' · '.$app)
            ->view('auth::emails.sign-in-details-changed-html', ['app' => $app])
            ->text('auth::texts.sign-in-details-changed-text', ['app' => $app]);
    }
}
