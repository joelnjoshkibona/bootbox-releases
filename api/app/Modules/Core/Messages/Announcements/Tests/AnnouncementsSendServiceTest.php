<?php

namespace App\Modules\Core\Messages\Announcements\Tests;

use App\Modules\Core\Messages\Announcements\AnnouncementsModel;
use App\Modules\Core\Messages\Announcements\Jobs\AnnouncementCsvDispatchJob;
use App\Modules\Core\Messages\Announcements\Jobs\AnnouncementDispatchJob;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Queue;

/**
 * AnnouncementsSendService has no generated counterpart (see the module's
 * grounding dossier, §1.5.8) — it is entirely hand-ported, so this coverage
 * has no generated scaffold to diff against either.
 *
 * Queue::fake() isolates every test from AnnouncementDispatchJob/
 * AnnouncementCsvDispatchJob's internals (notification fan-out, mail/SMS/push
 * dispatch) — this suite verifies the /send endpoint dispatches the right
 * job with the right arguments, not what the job does once queued.
 */
class AnnouncementsSendServiceTest extends AnnouncementsTestCase
{
    public function test_can_send_draft_announcement_with_user_recipients(): void
    {
        Queue::fake();

        $announcement = AnnouncementsModel::factory()->create([
            'recipients' => [
                ['type' => 'user', 'id' => UsersModel::DEVELOPER],
            ],
        ]);

        $response = $this->postJson("/api/announcements/{$announcement->uuid}/send");

        $response->assertStatus(200)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.status', 'sent');

        $this->assertDatabaseHas('announcements', [
            'uuid' => $announcement->uuid,
            'status' => 'sent',
        ]);

        Queue::assertPushed(AnnouncementDispatchJob::class, 1);
        Queue::assertNotPushed(AnnouncementCsvDispatchJob::class);
    }

    public function test_send_dispatches_csv_job_when_announcement_has_csv_media(): void
    {
        Queue::fake();

        $announcement = AnnouncementsModel::factory()->create([
            'csv_media_id' => 1,
            'recipients' => [],
        ]);

        $response = $this->postJson("/api/announcements/{$announcement->uuid}/send");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        Queue::assertPushed(AnnouncementCsvDispatchJob::class, 1);
        Queue::assertNotPushed(AnnouncementDispatchJob::class);
    }

    public function test_send_fails_when_no_recipients_can_be_resolved(): void
    {
        Queue::fake();

        // A "role" recipient pointing at a role id that does not exist
        // resolves to zero users — AnnouncementsSendService must reject this
        // rather than silently "sending" to nobody.
        $announcement = AnnouncementsModel::factory()->create([
            'recipients' => [
                ['type' => 'role', 'id' => 999999],
            ],
        ]);

        $response = $this->postJson("/api/announcements/{$announcement->uuid}/send");

        $response->assertStatus(422)
            ->assertJson(['status' => false]);

        $this->assertDatabaseHas('announcements', [
            'uuid' => $announcement->uuid,
            'status' => 'draft',
        ]);
        // Scoped to the announcement dispatch jobs rather than
        // Queue::assertNothingPushed() — RequestLoggingMiddleware/
        // HasActivityHistory push their own SaveRequestLog/SaveActivityLog
        // jobs on every request regardless of outcome, which is unrelated
        // to whether this failed send attempt queued a announcement job.
        Queue::assertNotPushed(AnnouncementDispatchJob::class);
        Queue::assertNotPushed(AnnouncementCsvDispatchJob::class);
    }

    public function test_cannot_send_already_sent_announcement(): void
    {
        Queue::fake();

        $announcement = AnnouncementsModel::factory()->sent()->create();

        $response = $this->postJson("/api/announcements/{$announcement->uuid}/send");

        $response->assertStatus(422)
            ->assertJson(['status' => false]);

        Queue::assertNotPushed(AnnouncementDispatchJob::class);
        Queue::assertNotPushed(AnnouncementCsvDispatchJob::class);
    }

    public function test_cannot_send_announcement_without_permission(): void
    {
        $announcement = $this->createAnnouncementFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson("/api/announcements/{$announcement->uuid}/send");

        $response->assertStatus(403);
    }
}
