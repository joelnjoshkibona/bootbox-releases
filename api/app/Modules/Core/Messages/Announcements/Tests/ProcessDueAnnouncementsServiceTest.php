<?php

namespace App\Modules\Core\Messages\Announcements\Tests;

use App\Modules\Core\Messages\Announcements\AnnouncementsModel;
use App\Modules\Core\Messages\Announcements\Jobs\AnnouncementDispatchJob;
use App\Modules\Core\Messages\Announcements\Services\ProcessDueAnnouncementsService;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * ProcessDueAnnouncementsService closes the gap AnnouncementsScheduleService alone
 * leaves open (see docs/module-patterns.md): nothing else ever reads
 * scheduled_at/next_run_at to actually send a announcement. Queue::fake()
 * isolates these tests from AnnouncementDispatchJob's own internals, same as
 * AnnouncementsSendServiceTest.
 */
class ProcessDueAnnouncementsServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    public function test_dispatches_a_due_one_time_announcement_and_records_a_completed_run(): void
    {
        Queue::fake();

        $announcement = AnnouncementsModel::factory()->create([
            'status' => 'scheduled',
            'is_recurring' => false,
            'next_run_at' => now()->subMinute(),
            'recipients' => [['type' => 'user', 'id' => UsersModel::DEVELOPER]],
        ]);

        app(ProcessDueAnnouncementsService::class)->execute();

        $announcement->refresh();
        $this->assertSame('sent', $announcement->status);
        $this->assertNotNull($announcement->sent_at);

        Queue::assertPushed(AnnouncementDispatchJob::class, 1);

        $this->assertDatabaseHas('scheduled_task_runs', [
            'task_key' => "announcement:{$announcement->uuid}",
            'task_type' => 'announcement',
            'status' => 'completed',
        ], 'logs_'.env('DB_DRIVER', 'sqlite'));
    }

    public function test_recurring_announcement_advances_next_run_at_instead_of_staying_sent(): void
    {
        Queue::fake();

        $announcement = AnnouncementsModel::factory()->create([
            'status' => 'scheduled',
            'is_recurring' => true,
            'cron_expression' => '* * * * *',
            'next_run_at' => now()->subMinute(),
            'recipients' => [['type' => 'user', 'id' => UsersModel::DEVELOPER]],
        ]);

        app(ProcessDueAnnouncementsService::class)->execute();

        $announcement->refresh();
        // AnnouncementsSendService::process() sets status='sent' -- the
        // recurring branch must overwrite that back to 'scheduled' with the
        // next occurrence, so a recurring announcement never permanently lands
        // on 'sent'.
        $this->assertSame('scheduled', $announcement->status);
        $this->assertNotNull($announcement->sent_at);
        $this->assertTrue($announcement->next_run_at->isFuture());

        Queue::assertPushed(AnnouncementDispatchJob::class, 1);
    }

    public function test_does_not_dispatch_a_announcement_that_is_not_yet_due(): void
    {
        Queue::fake();

        $announcement = AnnouncementsModel::factory()->create([
            'status' => 'scheduled',
            'is_recurring' => false,
            'next_run_at' => now()->addHour(),
            'recipients' => [['type' => 'user', 'id' => UsersModel::DEVELOPER]],
        ]);

        app(ProcessDueAnnouncementsService::class)->execute();

        $announcement->refresh();
        $this->assertSame('scheduled', $announcement->status);
        Queue::assertNotPushed(AnnouncementDispatchJob::class);
    }

    public function test_a_failed_send_is_recorded_as_a_failed_run_without_crashing(): void
    {
        Queue::fake();

        // A "role" recipient pointing at a role id that does not exist
        // resolves to zero users -- AnnouncementsSendService rejects this,
        // which ProcessDueAnnouncementsService must catch and record rather
        // than letting the whole scheduled tick die.
        $announcement = AnnouncementsModel::factory()->create([
            'status' => 'scheduled',
            'is_recurring' => false,
            'next_run_at' => now()->subMinute(),
            'recipients' => [['type' => 'role', 'id' => 999999]],
        ]);

        app(ProcessDueAnnouncementsService::class)->execute();

        $announcement->refresh();
        $this->assertSame('scheduled', $announcement->status);

        $this->assertDatabaseHas('scheduled_task_runs', [
            'task_key' => "announcement:{$announcement->uuid}",
            'status' => 'failed',
        ], 'logs_'.env('DB_DRIVER', 'sqlite'));
    }
}
