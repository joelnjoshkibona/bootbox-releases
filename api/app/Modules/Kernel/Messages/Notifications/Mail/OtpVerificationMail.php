<?php

namespace App\Modules\Kernel\Messages\Notifications\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class OtpVerificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public array $data) {}

    public function build(): self
    {
        $actionType = $this->data['action_type'] ?? '';

        return $this->subject(trim("{$actionType} OTP Verification"))
            ->view('auth::emails.otp-verification-html')
            ->text('auth::texts.otp-verification-text');
    }
}
