<?php

namespace App\Modules\Kernel\System\Queue\Tests;

use App\Modules\Kernel\System\Queue\Driver\QueuedCommand;
use App\Modules\Kernel\Users\Users\Mail\MemberInvitationMail;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * A job that implements ShouldBeEncrypted (the member invitation email: it carries a sign-in link) goes onto the
 * priority queue encrypted. The queue used to unserialize every command it stored, so the encrypted one failed with
 * "unserialize(): Error at offset 0", which a web request turns into an exception: the invitation was never queued
 * while the page said it was sent. The queue now reads a command the way Laravel's worker does.
 */
class QueueEncryptedJobTest extends TestCase
{
    private function runs()
    {
        return DB::connection('logs_'.env('DB_DRIVER', 'sqlite'))->table('queue_job_runs');
    }

    public function test_an_encrypted_email_is_queued_on_the_priority_queue(): void
    {
        config(['queue.default' => 'priority-database']);
        $before = $this->runs()->count();

        Mail::to('member@example.test')->queue(new MemberInvitationMail('https://app.example.test/accept-invitation?token=secret-token', 'Kilima Retail', 'Amina'));

        $this->assertSame($before + 1, $this->runs()->count());
        $payload = json_decode((string) $this->runs()->orderByDesc('id')->value('payload'), true);
        $this->assertStringNotContainsString('secret-token', (string) $payload['data']['command'], 'the sign-in link is not stored in clear');
        $this->assertInstanceOf(SendQueuedMailable::class, QueuedCommand::from($payload['data']['command']));
    }

    public function test_plain_and_encrypted_commands_are_read_and_junk_is_null(): void
    {
        $job = new QueueEncryptedProbeJob('hello');
        $this->assertSame('hello', QueuedCommand::from(serialize($job))?->word);
        $this->assertSame('hello', QueuedCommand::from(encrypt(serialize($job)))?->word);
        $this->assertNull(QueuedCommand::from('not a command'));
        $this->assertNull(QueuedCommand::from(null));
    }

    public function test_an_encrypted_job_is_queued_and_run_through_the_priority_queue(): void
    {
        Queue::connection('priority-database')->push(new QueueEncryptedProbeJob('probe-word-kept-secret'));
        $payload = json_decode((string) $this->runs()->orderByDesc('id')->value('payload'), true);
        $this->assertStringNotContainsString('probe-word-kept-secret', (string) $payload['data']['command']); // long enough never to appear in the encrypted text by chance
        $this->assertSame('probe-word-kept-secret', QueuedCommand::from($payload['data']['command'])?->word);
    }
}

class QueueEncryptedProbeJob implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue;

    public function __construct(public string $word) {}

    public function handle(): void {}
}
