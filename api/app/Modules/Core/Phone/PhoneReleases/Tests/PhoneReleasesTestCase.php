<?php

namespace App\Modules\Core\Phone\PhoneReleases\Tests;

use App\Modules\Core\Phone\PhoneReleaseChangelogEntries\PhoneReleaseChangelogEntriesModel;
use App\Modules\Core\Phone\PhoneReleases\PhoneReleasesModel;
use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * Shared base for every generated PhoneReleases test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture
 * builder below, so it is NOT protected from --force the way the split
 * *ServiceTest classes that extend it are.
 */
abstract class PhoneReleasesTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createPhoneReleaseFixture(array $overrides = []): PhoneReleasesModel
    {
        // Real media rows: a hard-coded id can collide with the ids an edit's new uploads get
        // (SQLite reuses ids after a rollback), and the edit then deletes its own new file.
        $mediaId = MediaModel::factory()->create()->id;

        $release = PhoneReleasesModel::create(array_merge([
            // Must match PhoneReleasesCreateService/EditService's
            // `regex:/^\d+\.\d+\.\d+$/` rule -- tests that re-submit this
            // value through the validated create/edit endpoints (e.g. the
            // duplicate-version case) need a value that is otherwise valid.
            'version' => '1.0.'.random_int(100000, 999999),
            'version_code' => random_int(100000, 999999),
            'apk_media_id' => $mediaId,
            'ota_media_id' => $mediaId,
            'is_active' => true,
            'is_mandatory' => true,
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();

        PhoneReleaseChangelogEntriesModel::create([
            'phone_release_id' => $release->id,
            'type' => 'NEW',
            'description' => 'Test changelog entry '.uniqid(),
            'created_by_id' => UsersModel::DEVELOPER,
        ]);

        return $release->fresh(['changelogEntries']);
    }

    /**
     * A minimal valid changelog_entries payload -- sent as a plain array
     * (Laravel's test HTTP client delivers array payload values as native
     * PHP arrays even through post()/put() calls that also carry
     * UploadedFile entries, unlike a real multipart request from a browser
     * or CURLFile which always arrives as a string -- see
     * PhoneReleasesCreateService::validateChangelogEntries()'s docblock).
     */
    protected function validChangelogEntriesPayload(): array
    {
        return [
            ['type' => 'NEW', 'description' => 'Test changelog entry '.uniqid()],
        ];
    }

    /**
     * Build a real, minimal ZIP file satisfying
     * PhoneReleasesCreateService::validateZipStructure() (must contain a
     * .env entry and a vendor/ directory entry). A plain
     * UploadedFile::fake()->create('bundle.zip', ...) is NOT real
     * ZIP-formatted content, so create-flow tests that need OTA upload to
     * actually succeed must use this instead.
     */
    protected function createFakeOtaZip(string $name = 'bundle.zip'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'ota').'.zip';
        $zip = new \ZipArchive;
        $zip->open($tmpPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $zip->addFromString('.env', 'APP_NAME=Test');
        $zip->addEmptyDir('vendor');
        $zip->close();

        return new UploadedFile($tmpPath, $name, 'application/zip', null, true);
    }
}
