<?php

namespace App\Modules\Kernel\Content\Media\Tests;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Content\Media\Services\MediaDeleteService;
use App\Modules\Kernel\Content\Media\Services\MediaService;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The delete itself refuses a file a module's record still points at ("media_references" in its module.json), not
 * only the endpoint's check: code calls MediaDeleteService and MediaService::deleteFile directly, and the trash can
 * erase a file for good. A caller letting go of the file names its own row, so only other records block it.
 */
class MediaDeleteHonorsReferencesTest extends MediaTestCase
{
    private function usedByALocation(): array
    {
        $media = $this->createMediumFixture();
        Storage::disk('local')->put($media->file_path, 'photo');
        $location = LocationsModel::factory()->root()->create(['photo_media_id' => $media->id]);

        return [$media, $location];
    }

    public function test_the_delete_service_refuses_a_file_a_record_still_uses(): void
    {
        [$media] = $this->usedByALocation();

        $result = app(MediaDeleteService::class)->execute([], ['uuid' => $media->uuid]);

        $this->assertFalse($result['status']);
        $this->assertSame(422, $result['code']);
        $this->assertFalse($result['data']['can_delete']);
        $this->assertSame(['locations.photo_media_id'], array_column($result['data']['relationships'], 'name'));
        $this->assertStringStartsWith('This record cannot be deleted: Used by 1 record(s) in locations (photo_media_id).', $result['message']);
        $this->assertNotSoftDeleted('media', ['id' => $media->id]);
        Storage::disk('local')->assertExists($media->file_path);
    }

    public function test_media_service_delete_file_refuses_too(): void
    {
        [$media] = $this->usedByALocation();

        try {
            app(MediaService::class)->deleteFile($media->id);
            $this->fail('A file a location shows was deleted.');
        } catch (\Exception $e) {
            $this->assertSame(422, $e->getCode());
        }

        $this->assertNotSoftDeleted('media', ['id' => $media->id]);
        Storage::disk('local')->assertExists($media->file_path);
    }

    public function test_the_record_letting_go_of_the_file_does_not_block_it(): void
    {
        [$media, $location] = $this->usedByALocation();

        $this->assertTrue(app(MediaService::class)->deleteFile($media->id, [['locations', $location->id]]));

        $this->assertSoftDeleted('media', ['id' => $media->id]);
    }

    public function test_another_record_still_blocks_a_file_one_record_lets_go_of(): void
    {
        [$media, $location] = $this->usedByALocation();
        LocationsModel::factory()->root()->create(['photo_media_id' => $media->id]);

        $result = app(MediaDeleteService::class)->releasing([['locations', $location->id]])->execute([], ['uuid' => $media->uuid]);

        $this->assertFalse($result['status']);
        $this->assertSame(1, $result['data']['relationships'][0]['count']);
        $this->assertNotSoftDeleted('media', ['id' => $media->id]);
    }

    public function test_deleting_a_phone_release_still_removes_its_own_files(): void
    {
        $this->needsModule('PhoneReleases');
        $media = $this->createMediumFixture();
        $uuid = (string) Str::uuid();
        DB::table('phone_releases')->insert([
            'uuid' => $uuid, 'version' => '1.0.0', 'version_code' => 100, 'apk_media_id' => $media->id,
            'is_active' => true, 'is_mandatory' => false, 'created_by_id' => UsersModel::DEVELOPER,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->deleteJson("/api/phone-releases/{$uuid}/delete")->assertOk();

        $this->assertDatabaseMissing('phone_releases', ['uuid' => $uuid]);
        $this->assertSoftDeleted('media', ['id' => $media->id]);
    }

    public function test_the_trash_does_not_erase_a_file_a_record_still_uses(): void
    {
        [$media] = $this->usedByALocation();
        MediaModel::whereKey($media->id)->first()->delete();

        $this->deleteJson("/api/trash/media/{$media->uuid}/force-delete")
            ->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('data.can_delete', false);

        $this->assertSoftDeleted('media', ['id' => $media->id]);
    }

    public function test_the_trash_still_erases_an_unused_file(): void
    {
        $media = $this->createMediumFixture();
        $media->delete();

        $this->deleteJson("/api/trash/media/{$media->uuid}/force-delete")->assertOk();

        $this->assertDatabaseMissing('media', ['id' => $media->id]);
    }
}
