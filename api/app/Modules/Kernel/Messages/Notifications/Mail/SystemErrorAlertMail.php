<?php

namespace App\Modules\Kernel\Messages\Notifications\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

class SystemErrorAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public array $data) {}

    public function build(): self
    {
        $appName = $this->data['app_name'] ?? '';
        $environment = $this->data['error_environment'] ?? '';
        $class = $this->data['error_class'] ?? '';
        // one short line: an exception message can be a whole SQL statement, and a mail server refuses a subject over 998 characters
        $message = Str::limit(trim((string) preg_replace('/\s+/', ' ', (string) ($this->data['error_message'] ?? ''))), 150);

        return $this->subject("[{$appName}] [{$environment}] {$class}: {$message}")
            ->view('notifications::emails.system-error-alert-html')
            ->text('notifications::texts.system-error-alert-text');
    }
}
