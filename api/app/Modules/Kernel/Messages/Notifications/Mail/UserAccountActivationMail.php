<?php

namespace App\Modules\Kernel\Messages\Notifications\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class UserAccountActivationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public array $data) {}

    public function build(): self
    {
        $appName = $this->data['app_name'] ?? '';

        return $this->subject("Welcome to {$appName} — Activate Your Account")
            ->view('users::emails.user-account-activation-html')
            ->text('users::texts.user-account-activation-text');
    }
}
