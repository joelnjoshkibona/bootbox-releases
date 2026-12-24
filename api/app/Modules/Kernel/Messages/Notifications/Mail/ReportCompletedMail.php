<?php

namespace App\Modules\Kernel\Messages\Notifications\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * No download link -- the /reports/{uuid}/download endpoint needs a bearer
 * token, so a bare email link can't authenticate. Points the user back to
 * the app instead, same reasoning as every other in-app-only-download flow.
 */
class ReportCompletedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public array $data) {}

    public function build(): self
    {
        $type = $this->data['report_type'] ?? 'report';

        return $this->subject("Your {$type} report is ready")
            ->view('reports::emails.report-completed-html')
            ->text('reports::texts.report-completed-text');
    }
}
