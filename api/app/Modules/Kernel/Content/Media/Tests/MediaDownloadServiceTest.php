<?php

namespace App\Modules\Kernel\Content\Media\Tests;

/**
 * MediaDownloadService is not a standard generated feature (see
 * MediaViewServiceTest's docblock) — hand-maintained.
 */
class MediaDownloadServiceTest extends MediaTestCase
{
    public function test_can_download_media_file(): void
    {
        $media = $this->createMediumFixture();

        $response = $this->get("/api/media/{$media->uuid}/download");

        $response->assertStatus(200);
        $response->assertHeader('Content-Disposition');
        $this->assertStringContainsString(
            $media->original_name,
            $response->headers->get('Content-Disposition')
        );
    }

    /**
     * Regression test for the "downloadMedia() never passed $request into
     * MediaDownloadService::execute()" bug fixed during this module's port
     * (see the module port dossier §1.1/§1.9) — before the fix, this
     * assertion could only be exercised by calling the service directly;
     * hitting the real HTTP route always took the full-file-download
     * branch and Range support was dead code in production.
     */
    public function test_download_supports_range_requests_via_real_route(): void
    {
        $media = $this->createMediumFixture();

        $response = $this->get("/api/media/{$media->uuid}/download", [
            'Range' => 'bytes=0-4',
        ]);

        $response->assertStatus(206);
        $response->assertHeader('Content-Range');
        $response->assertHeader('Accept-Ranges', 'bytes');
    }

    /**
     * Companion regression test: an If-None-Match matching the stored
     * sha256 ETag must short-circuit to 304 via the real HTTP route now
     * that $request actually reaches the service.
     */
    public function test_download_returns_304_for_matching_etag(): void
    {
        $media = $this->createMediumFixture();

        $response = $this->get("/api/media/{$media->uuid}/download", [
            'If-None-Match' => '"'.$media->sha256.'"',
        ]);

        $response->assertStatus(304);
    }

    public function test_cannot_download_medium_without_permission(): void
    {
        $media = $this->createMediumFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/media/{$media->uuid}/download");

        $response->assertStatus(403);
    }
}
