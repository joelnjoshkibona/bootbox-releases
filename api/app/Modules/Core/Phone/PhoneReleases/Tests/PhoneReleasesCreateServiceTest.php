<?php

namespace App\Modules\Core\Phone\PhoneReleases\Tests;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Http\UploadedFile;

class PhoneReleasesCreateServiceTest extends PhoneReleasesTestCase
{
    public function test_can_create_phone_release(): void
    {
        $payload = [
            // Must match the `regex:/^\d+\.\d+\.\d+$/` rule in
            // PhoneReleasesCreateService::validateData().
            'version' => '1.0.'.random_int(100000, 999999),
            'version_code' => random_int(100000, 999999),
            'changelog_entries' => $this->validChangelogEntriesPayload(),
            // PhoneReleasesController::createPhoneReleases() extracts these
            // via $request->file('apk_file')/('ota_file') -- the field names
            // must be 'apk_file'/'ota_file' (matching the real frontend's
            // FormData keys), not the 'apk_media_id'/'ota_media_id' DB column
            // names. The OTA file must be a real ZIP with a .env entry and a
            // vendor/ dir (see PhoneReleasesCreateService::validateZipStructure()) --
            // a plain UploadedFile::fake() stub is not real ZIP content and
            // always fails that check, so use createFakeOtaZip() instead.
            'apk_file' => UploadedFile::fake()->create('release.apk', 100),
            'ota_file' => $this->createFakeOtaZip(),
            'is_active' => '1',
            'is_mandatory' => '1',
        ];

        $response = $this->post('/api/phone-releases/create', $payload, ['Accept' => 'application/json']);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.version', $payload['version'])
            ->assertJsonPath('data.version_code', $payload['version_code'])
            ->assertJsonPath('data.changelog_entries.0.type', $payload['changelog_entries'][0]['type'])
            ->assertJsonPath('data.changelog_entries.0.description', $payload['changelog_entries'][0]['description'])
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.is_mandatory', true)
            ->assertJsonPath('data.created_by_id', (int) UsersModel::DEVELOPER);

        $this->assertNotNull(MediaModel::find((int) $response->json('data.apk_media_id')));
        $this->assertNotNull(MediaModel::find((int) $response->json('data.ota_media_id')));

        $this->assertDatabaseHas('phone_releases', ['version' => $payload['version']]);
    }

    public function test_create_phone_release_validation_fails_with_duplicate_version(): void
    {
        $fixture = $this->createPhoneReleaseFixture();

        $payload = [
            'version' => '1.0.'.random_int(100000, 999999),
            'version_code' => random_int(100000, 999999),
            'changelog_entries' => $this->validChangelogEntriesPayload(),
            // PhoneReleasesController::createPhoneReleases() extracts these
            // via $request->file('apk_file')/('ota_file') -- the field names
            // must be 'apk_file'/'ota_file' (matching the real frontend's
            // FormData keys), not the 'apk_media_id'/'ota_media_id' DB column
            // names. The OTA file must be a real ZIP with a .env entry and a
            // vendor/ dir (see PhoneReleasesCreateService::validateZipStructure()) --
            // a plain UploadedFile::fake() stub is not real ZIP content and
            // always fails that check, so use createFakeOtaZip() instead.
            'apk_file' => UploadedFile::fake()->create('release.apk', 100),
            'ota_file' => $this->createFakeOtaZip(),
            'is_active' => '1',
            'is_mandatory' => '1',
        ];
        $payload['version'] = $fixture->version;

        $response = $this->post('/api/phone-releases/create', $payload, ['Accept' => 'application/json']);

        // Unlike the field-format checks above, the duplicate-version rule
        // in PhoneReleasesCreateService::process() throws
        // `new ApplicationException('A release with this version already
        // exists')` with no second (errors) argument, so `data` is null here
        // rather than a `['version' => [...]]` structure -- assert on the
        // message instead.
        $response->assertStatus(422)
            ->assertJson(['status' => false])
            ->assertJsonPath('message', 'A release with this version already exists');
    }

    public function test_cannot_create_phone_release_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/phone-releases/create', []);

        $response->assertStatus(403);
    }

    public function test_create_phone_release_rejects_empty_changelog_entries(): void
    {
        $payload = [
            'version' => '1.0.'.random_int(100000, 999999),
            'version_code' => random_int(100000, 999999),
            'changelog_entries' => [],
            'apk_file' => UploadedFile::fake()->create('release.apk', 100),
            'is_active' => '1',
            'is_mandatory' => '1',
        ];

        $response = $this->post('/api/phone-releases/create', $payload, ['Accept' => 'application/json']);

        $response->assertStatus(422)
            ->assertJson(['status' => false])
            ->assertJsonPath('errors.changelog_entries', 'At least one changelog entry is required');
    }

    public function test_create_phone_release_rejects_invalid_changelog_entry_type(): void
    {
        $payload = [
            'version' => '1.0.'.random_int(100000, 999999),
            'version_code' => random_int(100000, 999999),
            'changelog_entries' => [['type' => 'NOT_A_REAL_TYPE', 'description' => 'Whatever']],
            'apk_file' => UploadedFile::fake()->create('release.apk', 100),
            'is_active' => '1',
            'is_mandatory' => '1',
        ];

        $response = $this->post('/api/phone-releases/create', $payload, ['Accept' => 'application/json']);

        $response->assertStatus(422)
            ->assertJson(['status' => false])
            ->assertJsonPath('errors.changelog_entries', 'Changelog entry #0 has an invalid type');
    }
}
