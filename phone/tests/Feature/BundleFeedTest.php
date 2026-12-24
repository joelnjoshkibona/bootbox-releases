<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * a bundle update in the feed is read here, offered only for this APK's code and only when newer than the bundle
 * running, and its address and hash never reach the interface; rollback sends a phone running a bundle back.
 */
class BundleFeedTest extends TestCase
{
    private const FEED = 'https://example.github.io/app-download/latest.json';

    private ?string $kept = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app-update.feed' => self::FEED, 'app-update.page' => '', 'nativephp.version' => '1.2.0', 'nativephp.version_code' => 12, 'nativephp.app_id' => 'com.example.app']);
        $this->kept = is_file(base_path('bundle.json')) ? file_get_contents(base_path('bundle.json')) : null;
        File::delete(base_path('bundle.json'));
    }

    protected function tearDown(): void
    {
        File::delete(base_path('bundle.json'));
        if ($this->kept !== null) {
            File::put(base_path('bundle.json'), $this->kept);
        }
        parent::tearDown();
    }

    /** What the fake page serves now: one fake for the whole test, so a test can change the feed between checks. */
    private ?array $served = null;

    private bool $faked = false;

    private function serve(?array $bundle): void
    {
        if (! $this->faked) {
            Http::fake([self::FEED.'*' => fn () => Http::response($this->served)]);
            $this->faked = true;
        }
        $this->served = ['app' => 'com.example.app', 'versionCode' => 12, 'versionName' => '1.2.0', 'minimumCode' => 1,
            'apk' => 'https://github.com/example/app-download/releases/download/v1.2.0/app-1.2.0.apk', 'sha256' => str_repeat('ab', 32), 'size' => 41_000_000,
            'bundle' => $bundle];
    }

    private function bundle(array $over = []): array
    {
        return array_merge(['forCode' => 12, 'number' => 2, 'url' => 'https://github.com/example/app-download/releases/download/v1.2.0-bundle2/app-1.2.0-bundle2.zip',
            'sha256' => str_repeat('CD', 32), 'size' => 11_000_000, 'date' => '2026-11-26', 'notes' => ['A clearer list']], $over);
    }

    private function running(int $number): void
    {
        File::put(base_path('bundle.json'), json_encode(['code' => 12, 'bundle' => $number, 'version' => '1.2.0', 'notes' => ['Running']]));
    }

    public function test_a_newer_bundle_for_this_apk_is_available_without_its_address_or_hash(): void
    {
        $this->serve($this->bundle());
        $r = $this->getJson('/api/native/update/check')->assertOk()
            ->assertJsonPath('state', 'current')
            ->assertJsonPath('bundle', ['state' => 'available', 'installed' => 0, 'number' => 2, 'size' => 11_000_000, 'notes' => ['A clearer list'], 'queued' => false]);
        $this->assertStringNotContainsString('bundle2.zip', $r->getContent());
        $this->assertStringNotContainsStringIgnoringCase(str_repeat('cd', 32), $r->getContent());
    }

    public function test_the_running_bundle_another_apks_bundle_or_a_malformed_one_is_not_offered(): void
    {
        $this->running(2);
        $this->serve($this->bundle());
        $this->getJson('/api/native/update/check')->assertJsonPath('bundle.state', 'current')->assertJsonPath('bundle.installed', 2);
        $this->getJson('/api/native/update/bundle/installed')->assertExactJson(['number' => 2, 'notes' => ['Running']]);

        File::delete(base_path('bundle.json'));
        foreach ([['forCode' => 13], ['sha256' => 'short'], ['url' => 'ftp://example.com/x.zip'], ['number' => 0], ['size' => '11']] as $over) {
            $this->serve($this->bundle($over));
            $this->getJson('/api/native/update/check')->assertOk()->assertJsonPath('bundle.state', 'current');
        }
    }

    public function test_rollback_sends_a_phone_running_a_bundle_back(): void
    {
        $this->serve(['forCode' => 12, 'number' => 0, 'rollback' => true]);
        $this->getJson('/api/native/update/check')->assertJsonPath('bundle.state', 'current');
        $this->running(1);
        $this->getJson('/api/native/update/check')->assertJsonPath('bundle.state', 'rollback');
    }

    public function test_the_bundle_actions_need_the_phone(): void
    {
        $this->serve($this->bundle());
        foreach (['bundle/download', 'bundle/restart', 'bundle/reset'] as $path) {
            $this->postJson("/api/native/update/{$path}")->assertStatus(409)->assertJsonPath('error', 'phone');
        }
    }
}
