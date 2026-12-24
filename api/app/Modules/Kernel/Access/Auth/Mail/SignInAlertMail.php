<?php

namespace App\Modules\Kernel\Access\Auth\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;

/** The email sent on every sign-in (SignInAlerts): what signed in, from where, and the two links to undo it. */
class SignInAlertMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public array $data) {}

    public function build(): self
    {
        $app = $this->data['app_name'] ?? config('app.name');
        $when = isset($this->data['when'])
            ? Carbon::parse($this->data['when'])->timezone(config('app.timezone'))->locale(app()->getLocale())->isoFormat('LLLL').' ('.config('app.timezone').')'
            : '';

        return $this->subject(__('mail.sign_in.heading').' · '.$app)
            ->view('auth::emails.sign-in-alert-html', ['when' => $when, 'app' => $app])
            ->text('auth::texts.sign-in-alert-text', ['when' => $when, 'app' => $app]);
    }
}
