<?php

namespace App\Modules\Kernel\Content\Media\Tests;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

class MediaCreateServiceTest extends MediaTestCase
{
    public function test_can_upload_media_file(): void
    {
        $file = UploadedFile::fake()->create(
            'upload.txt',
            'This is a plain text fixture uploaded by the Media feature test.'
        );

        $response = $this->postJson('/api/media/create', ['file' => $file]);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.original_name', 'upload.txt')
            ->assertJsonPath('data.extension', 'txt')
            ->assertJsonPath('data.mime_type', 'text/plain')
            ->assertJsonPath('data.disk', 'local');

        $this->assertDatabaseHas('media', [
            'original_name' => 'upload.txt',
            'extension' => 'txt',
        ]);

        Storage::disk('local')->assertExists($response->json('data.file_path'));
    }

    public function test_upload_rejects_blocked_extension(): void
    {
        // .exe is on MediaCreateService's blocked-extensions list, so the
        // upload must be rejected before a media row or file is created.
        // MIME type is forced to an allowed one (image/jpeg) so this genuinely
        // exercises validateFileSecurity()'s blocked-extensions check rather
        // than being rejected earlier by validateData()'s generic mimetypes
        // allowlist (which a fake .exe's default MIME type would also fail).
        $file = UploadedFile::fake()->create('malware.exe', 10, 'image/jpeg');

        $response = $this->postJson('/api/media/create', ['file' => $file]);

        $response->assertStatus(422)
            ->assertJson(['status' => false]);

        $this->assertDatabaseMissing('media', ['original_name' => 'malware.exe']);
    }

    public function test_upload_rejects_double_extension_disguise(): void
    {
        // "file.php.jpg" — a middle segment ("php") matches a blocked
        // extension, so validateFileSecurity()'s double-extension check
        // must reject it even though the final extension ("jpg") is allowed.
        $file = UploadedFile::fake()->create('shell.php.jpg', 'fake-jpeg-bytes');

        $response = $this->postJson('/api/media/create', ['file' => $file]);

        $response->assertStatus(422)
            ->assertJson(['status' => false]);

        $this->assertDatabaseMissing('media', ['original_name' => 'shell.php.jpg']);
    }

    public function test_cannot_create_medium_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/media/create', []);

        $response->assertStatus(403);
    }
}
