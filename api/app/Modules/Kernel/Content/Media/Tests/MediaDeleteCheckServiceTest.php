<?php

namespace App\Modules\Kernel\Content\Media\Tests;

use App\Modules\Kernel\Content\Media\Services\MediaDeleteCheckService;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class MediaDeleteCheckServiceTest extends MediaTestCase
{
    /**
     * phone_releases.apk_media_id has no database foreign key, so only the module's own declaration
     * ("media_references" in its module.json) makes the check see it.
     */
    public function test_delete_check_reports_blocking_relationship_for_media_used_by_phone_release(): void
    {
        $this->needsModule('PhoneReleases');
        $media = $this->createMediumFixture();

        DB::table('phone_releases')->insert([
            'uuid' => (string) Str::uuid(),
            'version' => '1.0.0',
            'version_code' => 100,
            'apk_media_id' => $media->id,
            'is_active' => true,
            'is_mandatory' => false,
            'created_by_id' => UsersModel::DEVELOPER,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->getJson("/api/media/{$media->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', false);

        $relationships = collect($response->json('data.relationships'))->pluck('name');
        $this->assertTrue($relationships->contains('phone_releases.apk_media_id'));
    }

    public function test_the_references_are_what_the_modules_declare(): void
    {
        $this->needsModule('PhoneReleases');
        $modules = [
            'Tasks' => ['manifest' => ['key' => 'Tasks', 'media_references' => ['tasks' => ['cover_media_id']]]],
            'TaskFiles' => ['manifest' => ['key' => 'TaskFiles', 'media_references' => ['tasks' => ['attachment_media_id', 'cover_media_id']]]],
            'Plain' => ['manifest' => ['key' => 'Plain']],
        ];

        $this->assertSame(['tasks' => ['module' => 'Tasks', 'columns' => ['cover_media_id', 'attachment_media_id']]], app(MediaDeleteCheckService::class)->references($modules));
    }

    public function test_every_declared_reference_is_a_real_column(): void
    {
        $references = app(MediaDeleteCheckService::class)->references();
        $this->assertNotEmpty($references, 'some module declares the files its records use (Locations always does)');
        foreach ($references as $table => ['module' => $module, 'columns' => $columns]) {
            foreach ($columns as $column) {
                $this->assertTrue(Schema::hasColumn($table, $column), "{$module} declares {$table}.{$column}, which does not exist");
            }
        }
    }

    public function test_a_file_a_location_shows_cannot_be_deleted(): void
    {
        $media = $this->createMediumFixture();
        $location = LocationsModel::factory()->root()->create(['photo_media_id' => $media->id]);

        $this->getJson("/api/media/{$media->uuid}/delete/check")->assertOk()->assertJsonPath('data.can_delete', false);
        $this->deleteJson("/api/media/{$media->uuid}/delete")->assertStatus(422);
        $this->assertNotNull($location->fresh());
    }
}
