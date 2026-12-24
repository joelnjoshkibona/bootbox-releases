<?php

namespace App\Modules\Core\Phone\PhoneReleases\Tests;

/**
 * version_code (a plain, guaranteed-increasing integer) is preferred over the
 * semver `version` string when the caller sends it -- see
 * PhoneReleasesCheckUpdateService::isNewer()'s own docblock for the full
 * rationale. The motivating scenario is a replace-in-place release (same
 * version string, bumped version_code): version_compare() alone can never
 * tell a device that already installed the bad build about the fix.
 */
class PhoneReleasesCheckUpdateServiceTest extends PhoneReleasesTestCase
{
    public function test_prefers_version_code_over_version_string_when_provided(): void
    {
        $this->createPhoneReleaseFixture(['version' => '2.0.0', 'version_code' => 100]);

        // Same version STRING as the release, but a lower version_code -- if the
        // comparison used the string alone this would report "up to date", which
        // is exactly the bug this test guards against.
        $response = $this->getJson('/api/mobile/ota/check?version=2.0.0&version_code=50');

        $response->assertStatus(200)
            ->assertJsonPath('data.update_available', true)
            ->assertJsonPath('data.latest_version', '2.0.0')
            ->assertJsonPath('data.latest_version_code', 100);
    }

    public function test_reports_up_to_date_when_version_code_matches(): void
    {
        $this->createPhoneReleaseFixture(['version' => '3.0.0', 'version_code' => 200]);

        $response = $this->getJson('/api/mobile/ota/check?version=3.0.0&version_code=200');

        $response->assertStatus(200)
            ->assertJsonPath('data.update_available', false)
            ->assertJsonPath('data.latest_version_code', 200);
    }

    public function test_a_zero_version_code_is_treated_as_unknown(): void
    {
        // The native bridge reports versionCode 0 when Android's PackageInfo can't be read --
        // that is "unknown", so the check must fall back to the version string.
        $this->createPhoneReleaseFixture(['version' => '6.0.0', 'version_code' => 500]);

        $this->getJson('/api/mobile/ota/check?version=6.0.0&version_code=0')
            ->assertStatus(200)->assertJsonPath('data.update_available', false);
    }

    public function test_falls_back_to_version_string_comparison_when_version_code_missing(): void
    {
        // An app build from before nativephp-mobile-updater's CheckVersion started
        // returning versionCode can't send what it doesn't have -- the endpoint
        // must keep working exactly as it did before for that caller.
        $this->createPhoneReleaseFixture(['version' => '4.0.0', 'version_code' => 300]);

        $response = $this->getJson('/api/mobile/ota/check?version=1.0.0');

        $response->assertStatus(200)
            ->assertJsonPath('data.update_available', true)
            ->assertJsonPath('data.latest_version', '4.0.0');
    }

    public function test_update_available_response_includes_structured_changelog_entries(): void
    {
        $release = $this->createPhoneReleaseFixture(['version' => '5.0.0', 'version_code' => 400]);
        $entry = $release->changelogEntries->first();

        $response = $this->getJson('/api/mobile/ota/check?version=1.0.0');

        $response->assertStatus(200)
            ->assertJsonPath('data.changelog_entries.0.type', $entry->type)
            ->assertJsonPath('data.changelog_entries.0.description', $entry->description);
    }
}
