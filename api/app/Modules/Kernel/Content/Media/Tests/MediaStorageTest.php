<?php

namespace App\Modules\Kernel\Content\Media\Tests;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\System\Settings\SettingsModel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Files are kept where the product says (MEDIA_DISK: S3 or any disk) and served from there: upload, view, download and
 * delete never assume this server's own disk. The upload settings narrow what the code accepts, never widen it.
 */
class MediaStorageTest extends MediaTestCase
{
    private string $elsewhere;

    /** A disk of the product's own driver, not this server's local one (as S3 would be). */
    private function useProductDisk(): void
    {
        $this->elsewhere = sys_get_temp_dir().'/media-elsewhere-'.uniqid();
        Storage::extend('elsewhere', fn ($app, array $config) => Storage::createLocalDriver(['root' => $config['root']]));
        config(['filesystems.disks.product' => ['driver' => 'elsewhere', 'root' => $this->elsewhere], 'filesystems.media_disk' => 'product']);
    }

    protected function tearDown(): void
    {
        if (isset($this->elsewhere)) {
            (new Filesystem)->deleteDirectory($this->elsewhere);
        }
        parent::tearDown();
    }

    private function setting(string $key, string $value): void
    {
        SettingsModel::query()->where('key', $key)->update(['value' => $value]);
        SettingsModel::bustCache();
    }

    public function test_a_file_is_kept_on_the_products_disk_and_served_and_deleted_from_there(): void
    {
        $this->useProductDisk();

        $uuid = $this->postJson('/api/media/create', ['file' => UploadedFile::fake()->createWithContent('notes.txt', 'kept elsewhere')])->assertStatus(201)->json('data.uuid');
        $media = MediaModel::where('uuid', $uuid)->firstOrFail();
        $this->assertSame('product', $media->disk);
        $this->assertFalse($media->isLocal());
        $this->assertFileExists($this->elsewhere.'/'.$media->file_path);

        $this->assertSame('kept elsewhere', $this->get("/api/media/{$uuid}/download")->assertOk()->streamedContent());
        $this->assertSame('kept elsewhere', $this->get("/api/media/{$uuid}/view")->assertOk()->streamedContent());
        $this->assertSame('kept elsewhere', stream_get_contents($media->readStream()));

        $this->deleteJson("/api/media/{$uuid}/delete")->assertOk();
        $this->assertFileDoesNotExist($this->elsewhere.'/'.$media->file_path);
    }

    public function test_the_public_disk_and_an_unknown_disk_are_never_chosen(): void
    {
        config(['filesystems.media_disk' => 'public']);
        $this->assertSame('local', MediaModel::diskForNew());
        config(['filesystems.media_disk' => 'nowhere']);
        $this->assertSame('local', MediaModel::diskForNew());
    }

    public function test_the_upload_settings_narrow_what_the_code_accepts_never_widen_it(): void
    {
        $this->setting('allowed_file_types', 'pdf, txt, exe');
        $this->postJson('/api/media/create', ['file' => UploadedFile::fake()->createWithContent('a.txt', 'ok')])->assertStatus(201);
        $this->postJson('/api/media/create', ['file' => UploadedFile::fake()->createWithContent('a.csv', "a,b\n")])->assertStatus(422);
        $this->postJson('/api/media/create', ['file' => UploadedFile::fake()->createWithContent('a.exe', 'MZ')])->assertStatus(422);

        $this->setting('max_upload_size_mb', '1');
        $this->postJson('/api/media/create', ['file' => UploadedFile::fake()->create('big.pdf', 2048, 'application/pdf')])->assertStatus(422);
    }
}
