<?php

namespace App\Modules\Core\Phone\PhoneReleases\Tests;

use App\Modules\Core\Phone\PhoneReleases\Services\AppVersionService;
use App\Modules\Kernel\System\Settings\SettingsModel;

/** GET /api/app/version: {latest, minimum, url, apk_url, size, sha256, version_code, minimum_code, released_at, changelog, bundle}, public, from the active releases. */
class AppVersionTest extends PhoneReleasesTestCase
{
    public function test_latest_is_the_newest_active_release_and_minimum_the_newest_mandatory_one(): void
    {
        $this->createPhoneReleaseFixture(['version' => '1.0.0', 'version_code' => 10, 'is_mandatory' => true]);
        $this->createPhoneReleaseFixture(['version' => '1.1.0', 'version_code' => 20, 'is_mandatory' => true]);
        $this->createPhoneReleaseFixture(['version' => '1.2.0', 'version_code' => 30, 'is_mandatory' => false]);
        $this->createPhoneReleaseFixture(['version' => '9.0.0', 'version_code' => 99, 'is_mandatory' => true, 'is_active' => false]);

        $this->getJson('/api/app/version')->assertOk()
            ->assertJsonPath('data.latest', '1.2.0')->assertJsonPath('data.minimum', '1.1.0')->assertJsonPath('data.url', app(AppVersionService::class)->page());
    }

    public function test_it_also_gives_the_direct_apk_link_size_and_changelog_for_the_in_app_update(): void
    {
        $release = $this->createPhoneReleaseFixture(['version' => '1.2.0', 'version_code' => 30, 'is_mandatory' => false]);

        $data = $this->getJson('/api/app/version')->assertOk()->json('data');

        $this->assertSame(url('/api/mobile/apk/download/1.2.0'), $data['apk_url']);
        $this->assertSame((int) $release->apkMedia->size, $data['size']);
        $this->assertSame([['type' => 'NEW', 'description' => $release->changelogEntries->first()->description]], $data['changelog']);
    }

    public function test_it_gives_what_the_updater_checks_and_shows(): void
    {
        $this->createPhoneReleaseFixture(['version' => '1.1.0', 'version_code' => 20, 'is_mandatory' => true]);
        $release = $this->createPhoneReleaseFixture(['version' => '1.2.0', 'version_code' => 30, 'is_mandatory' => false]);

        $data = $this->getJson('/api/app/version')->assertOk()->json('data');

        $this->assertSame([$release->apkMedia->sha256, 30, 20, $release->created_at->toDateString()], [$data['sha256'], $data['version_code'], $data['minimum_code'], $data['released_at']]);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $data['sha256']);
    }

    public function test_the_answer_is_never_cached(): void
    {
        $this->getJson('/api/app/version')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_the_link_is_the_get_the_app_page_on_the_website(): void
    {
        config(['app.frontend_url' => 'https://app.test/']);
        $this->createPhoneReleaseFixture(['version' => '1.0.0', 'version_code' => 10, 'is_mandatory' => false]);

        $this->getJson('/api/app/version')->assertJsonPath('data.url', 'https://app.test/app');
    }

    public function test_nothing_to_ask_without_a_release_or_with_downloads_off(): void
    {
        $none = ['latest' => null, 'minimum' => null, 'url' => null, 'apk_url' => null, 'size' => null, 'sha256' => null, 'version_code' => null, 'minimum_code' => null, 'released_at' => null, 'changelog' => [], 'bundle' => null];
        $this->getJson('/api/app/version')->assertOk()->assertJsonPath('data', $none);

        $this->createPhoneReleaseFixture(['version' => '1.0.0', 'version_code' => 10, 'is_mandatory' => false]);
        $this->getJson('/api/app/version')->assertJsonPath('data.minimum', null)->assertJsonPath('data.latest', '1.0.0');

        SettingsModel::query()->where('key', 'phone_downloads_enabled')->update(['value' => 'false']);
        SettingsModel::bustCache();
        $this->getJson('/api/app/version')->assertOk()->assertJsonPath('data', $none);
    }
}
