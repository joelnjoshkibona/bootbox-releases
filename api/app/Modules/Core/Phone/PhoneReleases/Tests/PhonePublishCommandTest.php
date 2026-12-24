<?php

namespace App\Modules\Core\Phone\PhoneReleases\Tests;

use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesModel;
use Illuminate\Support\Facades\Storage;

/** phone:publish puts a signed APK up as the newest active release (phone/scripts/release.sh runs it). */
class PhonePublishCommandTest extends PhoneReleasesTestCase
{
    /** @var string[] */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local'); // the Media module's disk: nothing lands in storage/app
    }

    protected function tearDown(): void
    {
        array_map('unlink', array_filter($this->files, 'is_file'));
        parent::tearDown();
    }

    private function apk(): string
    {
        // An APK is a ZIP: the Media module checks that the content matches the extension.
        $path = sys_get_temp_dir().'/bootbox-'.uniqid().'.apk';
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('AndroidManifest.xml', str_repeat('x', 2048));
        $zip->close();
        $this->files[] = $path;

        return $path;
    }

    public function test_publishes_the_apk_with_its_notes_and_the_app_sees_it(): void
    {
        $this->artisan('phone:publish', ['apk' => $this->apk(), 'version' => '1.0.0', 'code' => 7, '--note' => ['First release', 'FIXED: Back on the list']])
            ->expectsOutputToContain('Published 1.0.0 (7)')->assertSuccessful();

        $release = PhoneReleasesModel::query()->where('version', '1.0.0')->sole();
        $this->assertSame([7, true, false], [(int) $release->version_code, (bool) $release->is_active, (bool) $release->is_mandatory]);
        $this->assertSame([['NEW', 'First release'], ['FIXED', 'Back on the list']], $release->changelogEntries()->get()->map(fn ($e) => [$e->type, $e->description])->all());
        $this->getJson('/api/app/version')->assertJsonPath('data.latest', '1.0.0')->assertJsonPath('data.minimum', null);

        $this->artisan('phone:publish', ['apk' => $this->apk(), 'version' => '1.1.0', 'code' => 8, '--note' => ['Needs the new server'], '--mandatory' => true])->assertSuccessful();
        $this->getJson('/api/app/version')->assertJsonPath('data.minimum', '1.1.0');
    }

    public function test_refuses_a_missing_file_a_used_version_or_no_notes(): void
    {
        $this->artisan('phone:publish', ['apk' => '/nowhere.apk', 'version' => '1.0.0', 'code' => 1, '--note' => ['x']])->assertFailed();
        $this->artisan('phone:publish', ['apk' => $this->apk(), 'version' => '1.0.0', 'code' => 1])->assertFailed();
        $this->artisan('phone:publish', ['apk' => $this->apk(), 'version' => '1.0.0', 'code' => 1, '--note' => ['First']])->assertSuccessful();
        $this->artisan('phone:publish', ['apk' => $this->apk(), 'version' => '1.0.0', 'code' => 2, '--note' => ['Again']])->assertFailed();
        $this->assertSame(1, PhoneReleasesModel::query()->count());
    }
}
