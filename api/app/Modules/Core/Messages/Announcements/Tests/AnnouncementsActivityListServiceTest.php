<?php

namespace App\Modules\Core\Messages\Announcements\Tests;

class AnnouncementsActivityListServiceTest extends AnnouncementsTestCase
{
    public function test_can_view_announcement_activity_history(): void
    {
        $fixture = $this->createAnnouncementFixture();

        $response = $this->getJson("/api/announcements/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
