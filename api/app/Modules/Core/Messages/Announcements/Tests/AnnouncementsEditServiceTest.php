<?php

namespace App\Modules\Core\Messages\Announcements\Tests;

use App\Modules\Core\Messages\Announcements\AnnouncementsModel;

class AnnouncementsEditServiceTest extends AnnouncementsTestCase
{
    public function test_can_edit_draft_announcement(): void
    {
        $announcement = $this->createAnnouncementFixture();

        $response = $this->putJson("/api/announcements/{$announcement->uuid}/edit", [
            'title' => 'Updated Title',
        ]);

        $response->assertStatus(200)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.title', 'Updated Title');

        $this->assertDatabaseHas('announcements', [
            'uuid' => $announcement->uuid,
            'title' => 'Updated Title',
        ]);
    }

    public function test_cannot_edit_non_draft_announcement(): void
    {
        $announcement = AnnouncementsModel::factory()->sent()->create();

        $response = $this->putJson("/api/announcements/{$announcement->uuid}/edit", [
            'title' => 'Should Not Apply',
        ]);

        $response->assertStatus(422)
            ->assertJson(['status' => false]);

        $this->assertDatabaseMissing('announcements', [
            'uuid' => $announcement->uuid,
            'title' => 'Should Not Apply',
        ]);
    }

    public function test_cannot_edit_announcement_without_permission(): void
    {
        $announcement = $this->createAnnouncementFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->putJson("/api/announcements/{$announcement->uuid}/edit", []);

        $response->assertStatus(403);
    }
}
