<?php

namespace App\Modules\Kernel\Messages\Notifications\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class AdminForcePasswordResetMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public array $data) {}

    public function build(): self
    {
        $appName = $this->data['app_name'] ?? '';

        return $this->subject("Action Required — Reset Your {$appName} Password")
            ->view('users::emails.admin-force-password-reset-html')
            ->text('users::texts.admin-force-password-reset-text');
    }
}
