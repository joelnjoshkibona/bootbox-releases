<?php

namespace App\Modules\Core\Messages\Announcements\Tests;

use App\Modules\Core\Messages\Announcements\AnnouncementsModel;

class AnnouncementsDeleteCheckServiceTest extends AnnouncementsTestCase
{
    public function test_delete_check_blocks_non_draft_announcement(): void
    {
        $announcement = AnnouncementsModel::factory()->sent()->create();

        $response = $this->getJson("/api/announcements/{$announcement->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', false);

        $relationships = collect($response->json('data.relationships'))->pluck('name');
        $this->assertTrue($relationships->contains('status'));
    }
}
