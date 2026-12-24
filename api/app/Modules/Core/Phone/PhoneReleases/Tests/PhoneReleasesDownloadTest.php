<?php

namespace App\Modules\Core\Phone\PhoneReleases\Tests;

use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesModel;
use App\Modules\Kernel\Content\Media\MediaModel;
use Illuminate\Support\Facades\Storage;

/**
 * Regression coverage for a production 500: PhoneReleasesController's
 * download()/downloadApk() declared BinaryFileResponse|JsonResponse, but
 * MediaDownloadService::process() returns a StreamedResponse for any
 * request carrying a Range header (see its own docblock) — a case every
 * other generated PhoneReleases test missed entirely, since none of them
 * exercise these two hand-written download endpoints at all. PHP enforces a
 * method's declared return type against what it actually returns at that
 * call site, not against the wider union the underlying service declares,
 * so this could only be caught by hitting the real HTTP route with a real
 * Range header — calling the service directly bypasses the controller's
 * (buggy) signature entirely.
 */
class PhoneReleasesDownloadTest extends PhoneReleasesTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // MediaModel::factory() writes a real small file — isolate that
        // behind a fake disk so this suite never touches real storage.
        Storage::fake('local');
    }

    private function createReleaseWithRealApk(): PhoneReleasesModel
    {
        $media = MediaModel::factory()->create();

        return $this->createPhoneReleaseFixture([
            'apk_media_id' => $media->id,
            'ota_media_id' => $media->id,
        ]);
    }

    public function test_download_apk_returns_full_file(): void
    {
        $release = $this->createReleaseWithRealApk();

        $response = $this->get("/api/mobile/apk/download/{$release->version}");

        $response->assertStatus(200);
    }

    public function test_download_apk_supports_range_requests(): void
    {
        $release = $this->createReleaseWithRealApk();

        $response = $this->get("/api/mobile/apk/download/{$release->version}", [
            'Range' => 'bytes=0-4',
        ]);

        $response->assertStatus(206);
        $response->assertHeader('Content-Range');
        $response->assertHeader('Accept-Ranges', 'bytes');
    }

    public function test_download_ota_returns_full_file(): void
    {
        $release = $this->createReleaseWithRealApk();

        $response = $this->get("/api/mobile/ota/download/{$release->version}");

        $response->assertStatus(200);
    }

    public function test_download_ota_supports_range_requests(): void
    {
        $release = $this->createReleaseWithRealApk();

        $response = $this->get("/api/mobile/ota/download/{$release->version}", [
            'Range' => 'bytes=0-4',
        ]);

        $response->assertStatus(206);
        $response->assertHeader('Content-Range');
        $response->assertHeader('Accept-Ranges', 'bytes');
    }
}
