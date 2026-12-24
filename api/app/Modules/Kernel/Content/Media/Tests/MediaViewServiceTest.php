<?php

namespace App\Modules\Kernel\Content\Media\Tests;

use Illuminate\Support\Facades\Storage;

/**
 * MediaViewService is not a standard generated feature (view/edit are
 * deliberately excluded from module.json's features.backend to avoid a
 * viewMedia naming collision with the generic ViewServiceGenerator — see
 * the module port dossier §1.3) — nothing in the standard split-test
 * scaffold knows this endpoint exists, so this file is hand-maintained.
 */
class MediaViewServiceTest extends MediaTestCase
{
    public function test_can_view_media_file_inline(): void
    {
        $media = $this->createMediumFixture();

        $response = $this->get("/api/media/{$media->uuid}/view");

        $response->assertStatus(200);
        // response()->file() appends a charset to text/plain, so assert
        // containment rather than an exact match against the stored mime_type.
        $this->assertStringContainsString($media->mime_type, $response->headers->get('Content-Type'));
    }

    public function test_view_returns_422_for_missing_media_file_on_disk(): void
    {
        $media = $this->createMediumFixture();

        // Simulate the row surviving while the underlying file was lost.
        Storage::disk('local')->delete($media->file_path);

        $response = $this->getJson("/api/media/{$media->uuid}/view");

        $response->assertStatus(422)
            ->assertJson(['status' => false]);
    }

    public function test_cannot_view_medium_without_permission(): void
    {
        $media = $this->createMediumFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/media/{$media->uuid}/view");

        $response->assertStatus(403);
    }
}
