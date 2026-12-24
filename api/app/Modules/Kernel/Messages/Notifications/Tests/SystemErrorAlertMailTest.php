<?php

namespace App\Modules\Kernel\Messages\Notifications\Tests;

use App\Modules\Kernel\Messages\Notifications\Mail\SystemErrorAlertMail;
use Tests\TestCase;

/** The error alert's subject was the whole exception message: a SQL statement made it longer than the 998 characters a mail server accepts, so the alert itself failed. */
class SystemErrorAlertMailTest extends TestCase
{
    private function subject(string $message): string
    {
        $mail = (new SystemErrorAlertMail(['app_name' => 'Example Tasks', 'error_environment' => 'production', 'error_class' => 'QueryException', 'error_message' => $message]))->build();

        return $mail->subject;
    }

    public function test_a_long_multi_line_message_becomes_one_short_subject(): void
    {
        $subject = $this->subject("SQLSTATE[23000]: Duplicate entry\n".str_repeat('insert into `queue_job_logs` (`id`, `queue`) values (1, 2) ', 80));

        $this->assertLessThan(250, strlen($subject));
        $this->assertStringNotContainsString("\n", $subject);
        $this->assertStringStartsWith('[Example Tasks] [production] QueryException: SQLSTATE[23000]: Duplicate entry insert into', $subject);
    }
}
