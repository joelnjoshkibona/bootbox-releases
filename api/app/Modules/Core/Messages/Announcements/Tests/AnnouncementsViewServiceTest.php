<?php

namespace App\Modules\Core\Messages\Announcements\Tests;

class AnnouncementsViewServiceTest extends AnnouncementsTestCase
{
    public function test_can_view_announcement(): void
    {
        $announcement = $this->createAnnouncementFixture(['title' => 'Viewable Announcement']);

        $response = $this->getJson("/api/announcements/{$announcement->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $announcement->uuid)
            ->assertJsonPath('data.title', 'Viewable Announcement');
    }

    public function test_cannot_view_announcement_without_permission(): void
    {
        $announcement = $this->createAnnouncementFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/announcements/{$announcement->uuid}/view");

        $response->assertStatus(403);
    }
}
