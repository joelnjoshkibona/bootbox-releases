<?php

namespace App\Modules\Kernel\Messages\Notifications\Tests;

use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Transport\Smtp\SmtpTransport;
use Tests\TestCase;

/**
 * A queue worker keeps its mail connection between emails, and mail servers close an idle one long before Symfony checks
 * it (100 seconds): a sign-in code sent after a quiet spell then failed and waited about two minutes for its next try.
 */
class MailConnectionTest extends TestCase
{
    public function test_an_idle_mail_connection_is_checked_before_the_next_email(): void
    {
        config(['mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 2525]);

        $transport = Mail::mailer('smtp')->getSymfonyTransport();
        $this->assertInstanceOf(SmtpTransport::class, $transport);

        $threshold = (new \ReflectionProperty(SmtpTransport::class, 'pingThreshold'))->getValue($transport);
        $this->assertLessThanOrEqual(30, $threshold);
    }
}
