<?php

namespace App\Modules\Core\Phone\PhoneReleases\Tests;

use Illuminate\Support\Facades\Storage;

/**
 * phone:publish-bundle puts a bundle update (the phone app's own files) up for the release with that version code,
 * and GET /app/version offers it beside the APK; --rollback withdraws it.
 */
class PhonePublishBundleCommandTest extends PhoneReleasesTestCase
{
    /** @var string[] */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->files, 'is_file'));
        parent::tearDown();
    }

    /** A bundle zip as release.sh --bundle makes it: the app's Laravel with .version and bundle.json. */
    private function bundle(string $version = '1.2.0b30', int $code = 30, int $number = 1, bool $vendor = true): string
    {
        $path = sys_get_temp_dir().'/bootbox-bundle-'.uniqid().'.zip';
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('.version', $version."\n");
        $zip->addFromString('.env', "APP_NAME=Bootbox\n");
        if ($vendor) {
            $zip->addFromString('vendor/autoload.php', '<?php');
        }
        $zip->addFromString('public/spa/index.html', str_repeat('<p>x</p>', 300));
        $zip->addFromString('bundle.json', json_encode(['code' => $code, 'bundle' => $number, 'version' => '1.2.0', 'notes' => ['x']]));
        $zip->close();
        $this->files[] = $path;

        return $path;
    }

    public function test_a_bundle_is_published_for_its_release_and_offered_beside_the_apk(): void
    {
        // a release's old OTA file with no bundle number is not a bundle
        $release = $this->createPhoneReleaseFixture(['version' => '1.2.0', 'version_code' => 30, 'is_mandatory' => false]);
        $this->getJson('/api/app/version')->assertJsonPath('data.bundle', null);

        $zip = $this->bundle();
        $this->artisan('phone:publish-bundle', ['code' => 30, 'zip' => $zip, '--note' => ['A clearer list']])
            ->expectsOutputToContain('Published bundle 1 for 1.2.0 (30)')->assertSuccessful();

        $bundle = $this->getJson('/api/app/version')->assertOk()->json('data.bundle');
        $this->assertSame([30, 1, url('/api/mobile/ota/download/1.2.0'), filesize($zip), ['A clearer list']], [$bundle['for_code'], $bundle['number'], $bundle['url'], $bundle['size'], $bundle['notes']]);
        $this->assertSame(hash_file('sha256', $zip), $bundle['sha256']);
        $this->assertSame(1, (int) $release->fresh()->ota_number);

        // the next one is number 2
        $this->artisan('phone:publish-bundle', ['code' => 30, 'zip' => $this->bundle(number: 2)])->assertSuccessful();
        $this->getJson('/api/app/version')->assertJsonPath('data.bundle.number', 2);
    }

    public function test_a_zip_not_built_for_that_apk_is_refused(): void
    {
        $this->createPhoneReleaseFixture(['version' => '1.2.0', 'version_code' => 30, 'is_mandatory' => false]);

        $this->artisan('phone:publish-bundle', ['code' => 31, 'zip' => $this->bundle()])->assertFailed(); // no such release
        $this->artisan('phone:publish-bundle', ['code' => 30, 'zip' => $this->bundle(version: '1.2.0b31')])->expectsOutputToContain('not 1.2.0b30')->assertFailed();
        $this->artisan('phone:publish-bundle', ['code' => 30, 'zip' => $this->bundle(number: 2)])->expectsOutputToContain('bundle 1')->assertFailed();
        $this->artisan('phone:publish-bundle', ['code' => 30, 'zip' => $this->bundle(code: 29)])->assertFailed();
        $this->artisan('phone:publish-bundle', ['code' => 30, 'zip' => $this->bundle(vendor: false)])->expectsOutputToContain('vendor')->assertFailed();
        $this->artisan('phone:publish-bundle', ['code' => 30, 'zip' => '/nowhere.zip'])->assertFailed();
        $this->getJson('/api/app/version')->assertJsonPath('data.bundle', null);
    }

    public function test_rollback_withdraws_the_bundle_and_the_next_one_counts_on(): void
    {
        $this->createPhoneReleaseFixture(['version' => '1.2.0', 'version_code' => 30, 'is_mandatory' => false]);
        $this->artisan('phone:publish-bundle', ['code' => 30, 'zip' => $this->bundle()])->assertSuccessful();

        $this->artisan('phone:publish-bundle', ['code' => 30, '--rollback' => true])->expectsOutputToContain('Withdrew bundle 1')->assertSuccessful();
        $this->getJson('/api/app/version')->assertJsonPath('data.bundle', ['for_code' => 30, 'number' => 0, 'rollback' => true]);
        $this->artisan('phone:publish-bundle', ['code' => 30, '--rollback' => true])->assertFailed(); // nothing left to withdraw

        $this->artisan('phone:publish-bundle', ['code' => 30, 'zip' => $this->bundle(number: 2)])->assertSuccessful();
        $this->getJson('/api/app/version')->assertJsonPath('data.bundle.number', 2);
    }

    public function test_the_bundle_downloads_from_the_public_route(): void
    {
        $this->createPhoneReleaseFixture(['version' => '1.2.0', 'version_code' => 30, 'is_mandatory' => false]);
        $zip = $this->bundle();
        $this->artisan('phone:publish-bundle', ['code' => 30, 'zip' => $zip])->assertSuccessful();

        $this->get('/api/mobile/ota/download/1.2.0')->assertOk();
    }
}
