<?php

namespace App\Modules\Core\Phone\PhoneReleases\Tests;

/**
 * PhoneReleasesController::changelog() -- GET /api/mobile/changelog. Public
 * (no auth), returns every active release newest-first with its structured
 * entries. Powers the phone app's dedicated Changelog page.
 */
class PhoneReleasesChangelogTest extends PhoneReleasesTestCase
{
    public function test_returns_active_releases_newest_first_with_entries(): void
    {
        $older = $this->createPhoneReleaseFixture(['version' => '1.0.0', 'version_code' => 1]);
        $newer = $this->createPhoneReleaseFixture(['version' => '2.0.0', 'version_code' => 2]);

        $response = $this->getJson('/api/mobile/changelog');

        $response->assertStatus(200)
            ->assertJsonPath('data.0.version', $newer->version)
            ->assertJsonPath('data.1.version', $older->version)
            ->assertJsonPath('data.0.entries.0.type', $newer->changelogEntries->first()->type)
            ->assertJsonPath('data.0.entries.0.description', $newer->changelogEntries->first()->description);
    }

    public function test_excludes_inactive_releases(): void
    {
        $this->createPhoneReleaseFixture(['version' => '1.0.0', 'version_code' => 1, 'is_active' => false]);
        $active = $this->createPhoneReleaseFixture(['version' => '2.0.0', 'version_code' => 2, 'is_active' => true]);

        $response = $this->getJson('/api/mobile/changelog');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.version', $active->version);
    }
}
