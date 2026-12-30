<?php

namespace App\Modules\Kernel\System\Queue\Tests;

use App\Modules\Kernel\Messages\Notifications\Services\NotificationDispatchService;
use App\Modules\Kernel\System\Logs\Jobs\SaveErrorLog;
use App\Modules\Kernel\System\Logs\Jobs\SaveRequestLog;
use App\Modules\Kernel\System\Queue\Jobs\SendNotificationJob;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Queue\Events\JobQueueing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\TestCase;

/**
 * With a queue worker running, a job handed over while its save is still open is picked up before the record is there:
 * the message was then lost ("Notification not found") and stayed queued. The other tests run jobs at once (the sync
 * queue), so only this one sees it.
 */
class JobsWaitForTheSaveTest extends TestCase
{
    /** @var list<string> the job classes handed to the queue */
    private array $queued = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'priority-database']);
        Event::listen(JobQueueing::class, function (JobQueueing $event) {
            $this->queued[] = is_object($event->job) ? $event->job::class : (string) $event->job;
        });
    }

    private function sent(string $job): int
    {
        return count(array_keys($this->queued, $job, true));
    }

    public function test_a_message_is_handed_to_the_queue_only_once_what_it_is_about_is_saved(): void
    {
        DB::transaction(function () {
            app(NotificationDispatchService::class)->dispatch(UsersModel::DEVELOPER, 'user.force_password_reset', ['name' => 'Amina'], ['email']);
            $this->assertSame(0, $this->sent(SendNotificationJob::class), 'the save is still open');
        });
        $this->assertSame(1, $this->sent(SendNotificationJob::class));
    }

    public function test_a_save_that_fails_sends_no_message_but_keeps_its_error_and_request_log(): void
    {
        try {
            DB::transaction(function () {
                app(NotificationDispatchService::class)->dispatch(UsersModel::DEVELOPER, 'user.force_password_reset', ['name' => 'Amina'], ['email']);
                SaveErrorLog::dispatch(['message' => 'The save failed']);
                SaveRequestLog::dispatch(['url' => '/api/tasks']);
                throw new RuntimeException('The save failed');
            });
        } catch (RuntimeException) {
        }
        $this->assertSame(0, $this->sent(SendNotificationJob::class));
        $this->assertSame([1, 1], [$this->sent(SaveErrorLog::class), $this->sent(SaveRequestLog::class)]);
    }

    public function test_every_queue_a_server_can_run_waits_for_the_save(): void
    {
        foreach (['database', 'redis', 'priority-database'] as $name) {
            $this->assertTrue(config("queue.connections.{$name}.after_commit"), "{$name}: a job handed over before the save is lost");
        }
    }
}
