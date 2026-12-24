<?php

namespace App\Modules\Core\Messages\Announcements\Tests;

use App\Modules\Core\Messages\Announcements\AnnouncementsModel;

class AnnouncementsDeleteServiceTest extends AnnouncementsTestCase
{
    public function test_can_delete_draft_announcement(): void
    {
        $announcement = $this->createAnnouncementFixture();

        $response = $this->deleteJson("/api/announcements/{$announcement->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSoftDeleted('announcements', ['id' => $announcement->id]);
    }

    public function test_cannot_delete_non_draft_announcement(): void
    {
        $announcement = AnnouncementsModel::factory()->sent()->create();

        $response = $this->deleteJson("/api/announcements/{$announcement->uuid}/delete");

        $response->assertStatus(422)
            ->assertJson(['status' => false]);

        $this->assertDatabaseHas('announcements', [
            'id' => $announcement->id,
            'deleted_at' => null,
        ]);
    }

    public function test_cannot_delete_announcement_without_permission(): void
    {
        $announcement = $this->createAnnouncementFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->deleteJson("/api/announcements/{$announcement->uuid}/delete");

        $response->assertStatus(403);
    }
}
