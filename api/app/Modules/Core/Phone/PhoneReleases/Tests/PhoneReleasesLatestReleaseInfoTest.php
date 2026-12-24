<?php

namespace App\Modules\Core\Phone\PhoneReleases\Tests;

use App\Modules\Kernel\Content\Media\MediaModel;

/**
 * GET /api/mobile/release/latest -- the download landing page's own entry
 * point into the same public release-info shape publicReleaseInfo() already
 * returns for a known {version}, just resolving the newest ACTIVE release
 * instead of requiring the caller to already know one.
 */
class PhoneReleasesLatestReleaseInfoTest extends PhoneReleasesTestCase
{
    public function test_returns_the_highest_version_code_among_active_releases(): void
    {
        // createPhoneReleaseFixture()'s own apk_media_id/ota_media_id
        // defaults (a hardcoded id: 1) don't reliably resolve to a real
        // Media row -- create one for real here so apkMedia (and the
        // apk.download_url this test actually asserts on) resolves.
        $apkMedia = MediaModel::factory()->create();

        $this->createPhoneReleaseFixture(['version' => '1.0.0', 'version_code' => 10]);
        $newest = $this->createPhoneReleaseFixture([
            'version' => '2.0.0',
            'version_code' => 30,
            'apk_media_id' => $apkMedia->id,
        ]);
        $this->createPhoneReleaseFixture(['version' => '1.5.0', 'version_code' => 20]);

        $response = $this->getJson('/api/mobile/release/latest');

        $response->assertStatus(200)
            ->assertJsonPath('data.version', $newest->version)
            ->assertJsonPath('data.version_code', $newest->version_code)
            ->assertJsonPath('data.apk.download_url', url("/api/mobile/apk/download/{$newest->version}"))
            ->assertJsonPath('data.apk.file_size', $apkMedia->size);
    }

    public function test_excludes_inactive_releases_even_with_a_higher_version_code(): void
    {
        $active = $this->createPhoneReleaseFixture(['version' => '1.0.0', 'version_code' => 10, 'is_active' => true]);
        $this->createPhoneReleaseFixture(['version' => '9.0.0', 'version_code' => 999, 'is_active' => false]);

        $response = $this->getJson('/api/mobile/release/latest');

        $response->assertStatus(200)->assertJsonPath('data.version', $active->version);
    }

    public function test_404_when_no_active_release_exists(): void
    {
        $this->createPhoneReleaseFixture(['is_active' => false]);

        $response = $this->getJson('/api/mobile/release/latest');

        $response->assertStatus(404);
    }
}
