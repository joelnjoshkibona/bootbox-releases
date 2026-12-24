<?php

namespace App\Modules\Core\Messages\Announcements\Tests;

class AnnouncementsListServiceTest extends AnnouncementsTestCase
{
    public function test_can_list_announcements(): void
    {
        $f1 = $this->createAnnouncementFixture();
        $f2 = $this->createAnnouncementFixture();
        $f3 = $this->createAnnouncementFixture();

        $response = $this->getJson('/api/announcements/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_cannot_list_announcements_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/announcements/list');

        $response->assertStatus(403);
    }

    public function test_cannot_bulk_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/announcements/bulk-action', []);

        $response->assertStatus(403);
    }
}
