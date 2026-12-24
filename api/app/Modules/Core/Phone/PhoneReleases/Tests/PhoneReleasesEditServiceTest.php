<?php

namespace App\Modules\Core\Phone\PhoneReleases\Tests;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Http\UploadedFile;

class PhoneReleasesEditServiceTest extends PhoneReleasesTestCase
{
    public function test_can_edit_phone_release(): void
    {
        $fixture = $this->createPhoneReleaseFixture();

        $payload = [
            // Must match the `regex:/^\d+\.\d+\.\d+$/` rule in
            // PhoneReleasesEditService::validateData().
            'version' => '2.0.'.random_int(100000, 999999),
            'version_code' => random_int(100000, 999999),
            'changelog_entries' => $this->validChangelogEntriesPayload(),
            // PhoneReleasesController::editPhoneReleases() extracts these via
            // $request->file('apk_file')/('ota_file') -- the field names must be
            // 'apk_file'/'ota_file' (matching the real frontend's FormData keys),
            // not the 'apk_media_id'/'ota_media_id' DB column names. Extensions
            // must satisfy the service's .apk/.zip checks.
            'apk_file' => UploadedFile::fake()->create('release.apk', 100),
            'ota_file' => UploadedFile::fake()->create('bundle.zip', 100),
            'is_active' => '1',
            'is_mandatory' => '1',
        ];

        $response = $this->post("/api/phone-releases/{$fixture->uuid}/edit", $payload + ['_method' => 'PUT'], ['Accept' => 'application/json']);

        $response->assertStatus(200)
            ->assertJsonPath('data.version', $payload['version'])
            ->assertJsonPath('data.version_code', $payload['version_code'])
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.is_mandatory', true)
            ->assertJsonPath('data.updated_by_id', (int) UsersModel::DEVELOPER);

        $this->assertNotNull(MediaModel::find((int) $response->json('data.apk_media_id')));
        $this->assertNotNull(MediaModel::find((int) $response->json('data.ota_media_id')));

        $this->assertDatabaseHas('phone_releases', [
            'uuid' => $fixture->uuid,
            'version' => $payload['version'],
            'version_code' => $payload['version_code'],
            'is_active' => $payload['is_active'],
            'is_mandatory' => $payload['is_mandatory'],
        ]);

        // The fixture's original "NEW" entry must be replaced (sync deletes
        // rows missing a matching uuid), not left alongside the new one.
        $this->assertDatabaseCount('phone_release_changelog_entries', 1);
        $this->assertDatabaseHas('phone_release_changelog_entries', [
            'phone_release_id' => $fixture->id,
            'type' => $payload['changelog_entries'][0]['type'],
            'description' => $payload['changelog_entries'][0]['description'],
        ]);
    }

    public function test_can_edit_phone_release_without_reuploading_apk_media_id(): void
    {
        $fixture = $this->createPhoneReleaseFixture();
        $originalFileValue = $fixture->apk_media_id;

        $payload = [
            // Must match the `regex:/^\d+\.\d+\.\d+$/` rule in
            // PhoneReleasesEditService::validateData().
            'version' => '2.0.'.random_int(100000, 999999),
            'version_code' => random_int(100000, 999999),
            'changelog_entries' => $this->validChangelogEntriesPayload(),
            'is_active' => true,
            'is_mandatory' => true,
        ];

        $response = $this->putJson("/api/phone-releases/{$fixture->uuid}/edit", $payload);

        $response->assertStatus(200);

        $this->assertEquals($originalFileValue, $response->json('data.apk_media_id'));
    }

    public function test_edit_phone_release_rejects_empty_changelog_entries(): void
    {
        $fixture = $this->createPhoneReleaseFixture();

        $payload = [
            'version' => '2.0.'.random_int(100000, 999999),
            'version_code' => random_int(100000, 999999),
            'changelog_entries' => [],
            'is_active' => true,
            'is_mandatory' => true,
        ];

        $response = $this->putJson("/api/phone-releases/{$fixture->uuid}/edit", $payload);

        $response->assertStatus(422)
            ->assertJsonPath('errors.changelog_entries', 'At least one changelog entry is required');
    }

    public function test_edit_phone_release_syncs_entries_by_uuid(): void
    {
        $fixture = $this->createPhoneReleaseFixture();
        $keptEntry = $fixture->changelogEntries->first();

        $payload = [
            'version' => '2.0.'.random_int(100000, 999999),
            'version_code' => random_int(100000, 999999),
            'changelog_entries' => [
                ['uuid' => $keptEntry->uuid, 'type' => 'FIXED', 'description' => 'Now fixed for real'],
                ['type' => 'NEW', 'description' => 'A brand new entry'],
            ],
            'is_active' => true,
            'is_mandatory' => true,
        ];

        $response = $this->putJson("/api/phone-releases/{$fixture->uuid}/edit", $payload);

        $response->assertStatus(200);

        // The kept row is updated in place (same uuid, new type/description),
        // and exactly one new row is created -- two total, not three.
        $this->assertDatabaseCount('phone_release_changelog_entries', 2);
        $this->assertDatabaseHas('phone_release_changelog_entries', [
            'uuid' => $keptEntry->uuid,
            'type' => 'FIXED',
            'description' => 'Now fixed for real',
        ]);
        $this->assertDatabaseHas('phone_release_changelog_entries', [
            'phone_release_id' => $fixture->id,
            'type' => 'NEW',
            'description' => 'A brand new entry',
        ]);
    }

    public function test_cannot_edit_phone_release_without_permission(): void
    {
        $fixture = $this->createPhoneReleaseFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->putJson("/api/phone-releases/{$fixture->uuid}/edit", []);

        $response->assertStatus(403);
    }
}
