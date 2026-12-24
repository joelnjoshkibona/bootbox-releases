<?php

namespace App\Modules\Kernel\Content\Media\Tests;

class MediaListServiceTest extends MediaTestCase
{
    public function test_can_list_media(): void
    {
        $f1 = $this->createMediumFixture();
        $f2 = $this->createMediumFixture();
        $f3 = $this->createMediumFixture();

        $response = $this->getJson('/api/media/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_cannot_list_media_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/media/list');

        $response->assertStatus(403);
    }

    public function test_cannot_bulk_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/media/bulk-action', []);

        $response->assertStatus(403);
    }
}
