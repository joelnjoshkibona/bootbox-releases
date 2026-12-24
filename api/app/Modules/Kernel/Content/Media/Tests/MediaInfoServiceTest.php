<?php

namespace App\Modules\Kernel\Content\Media\Tests;

/**
 * MediaInfoService is not a standard generated feature (see
 * MediaViewServiceTest's docblock) — hand-maintained. Its response shape
 * (formatMediaInfo()) is consumed directly by MediaViewModal.vue,
 * MediaDetailsLayout.vue and MediaDetailsOverviewPage.vue on the frontend.
 */
class MediaInfoServiceTest extends MediaTestCase
{
    public function test_can_get_media_info(): void
    {
        $media = $this->createMediumFixture();

        $response = $this->getJson("/api/media/{$media->uuid}/info");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $media->uuid)
            ->assertJsonPath('data.original_name', $media->original_name)
            ->assertJsonPath('data.size', $media->size)
            ->assertJsonPath('data.file_exists', true);
    }

    public function test_cannot_get_media_info_without_permission(): void
    {
        $media = $this->createMediumFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/media/{$media->uuid}/info");

        $response->assertStatus(403);
    }
}
