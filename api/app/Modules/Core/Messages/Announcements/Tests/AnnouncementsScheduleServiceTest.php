<?php

namespace App\Modules\Core\Messages\Announcements\Tests;

/**
 * AnnouncementsScheduleService has no generated counterpart (see the module's
 * grounding dossier, §1.5.9) — entirely hand-ported.
 */
class AnnouncementsScheduleServiceTest extends AnnouncementsTestCase
{
    public function test_can_schedule_draft_announcement(): void
    {
        $announcement = $this->createAnnouncementFixture();
        $scheduledAt = now()->addDay()->format('Y-m-d H:i:s');

        $response = $this->postJson("/api/announcements/{$announcement->uuid}/schedule", [
            'scheduled_at' => $scheduledAt,
        ]);

        $response->assertStatus(200)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.status', 'scheduled');

        $this->assertDatabaseHas('announcements', [
            'uuid' => $announcement->uuid,
            'status' => 'scheduled',
        ]);
    }

    public function test_schedule_requires_a_future_date(): void
    {
        $announcement = $this->createAnnouncementFixture();

        $response = $this->postJson("/api/announcements/{$announcement->uuid}/schedule", [
            'scheduled_at' => now()->subDay()->format('Y-m-d H:i:s'),
        ]);

        $response->assertStatus(422);

        $this->assertDatabaseHas('announcements', [
            'uuid' => $announcement->uuid,
            'status' => 'draft',
        ]);
    }

    public function test_cannot_schedule_announcement_without_permission(): void
    {
        $announcement = $this->createAnnouncementFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson("/api/announcements/{$announcement->uuid}/schedule", [
            'scheduled_at' => now()->addDay()->format('Y-m-d H:i:s'),
        ]);

        $response->assertStatus(403);
    }

    public function test_can_schedule_announcement_as_recurring(): void
    {
        $announcement = $this->createAnnouncementFixture();

        $response = $this->postJson("/api/announcements/{$announcement->uuid}/schedule", [
            'mode' => 'recurring',
            'cron_expression' => '0 9 * * *',
        ]);

        $response->assertStatus(200)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.status', 'scheduled')
            ->assertJsonPath('data.is_recurring', true)
            ->assertJsonPath('data.cron_expression', '0 9 * * *');

        $this->assertNotNull($response->json('data.next_run_at'));

        $this->assertDatabaseHas('announcements', [
            'uuid' => $announcement->uuid,
            'status' => 'scheduled',
            'is_recurring' => true,
            'cron_expression' => '0 9 * * *',
        ]);
    }

    public function test_recurring_schedule_rejects_an_invalid_cron_expression(): void
    {
        $announcement = $this->createAnnouncementFixture();

        $response = $this->postJson("/api/announcements/{$announcement->uuid}/schedule", [
            'mode' => 'recurring',
            'cron_expression' => 'not a cron expression',
        ]);

        $response->assertStatus(422);

        $this->assertDatabaseHas('announcements', [
            'uuid' => $announcement->uuid,
            'status' => 'draft',
            'is_recurring' => false,
        ]);
    }
}
