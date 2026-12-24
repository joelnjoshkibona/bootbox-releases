<?php

namespace App\Modules\Kernel\Content\Media\Tests;

use Illuminate\Support\Facades\Storage;

class MediaDeleteServiceTest extends MediaTestCase
{
    public function test_can_delete_media_file(): void
    {
        $media = $this->createMediumFixture();

        $response = $this->deleteJson("/api/media/{$media->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSoftDeleted('media', ['id' => $media->id]);
        Storage::disk('local')->assertMissing($media->file_path);
    }

    public function test_cannot_delete_medium_without_permission(): void
    {
        $fixture = $this->createMediumFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->deleteJson("/api/media/{$fixture->uuid}/delete");

        $response->assertStatus(403);
    }
}
