<?php

namespace App\Modules\Kernel\Content\Media;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * @extends Factory<MediaModel>
 */
class MediaFactory extends Factory
{
    protected $model = MediaModel::class;

    /**
     * Define the model's default state.
     *
     * Unlike most reference-data factories, a media row is meaningless
     * without a real file behind it — MediaModel::getFullPath()/fileExists(),
     * and the view/download/info services all stat the file on the
     * configured disk. So this factory actually writes a small real file to
     * the "local" disk (faked via Storage::fake('local') in tests) and
     * points the row at it, mirroring what MediaCreateService::beforeCreate()
     * does for a real upload.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $extension = 'txt';
        $content = 'Media factory fixture file '.Str::uuid();
        $relativePath = 'media/'.Str::uuid().'.'.$extension;

        Storage::disk('local')->put($relativePath, $content);

        return [
            // The media.uuid column relies on a DB-level default expression
            // (see the create_media_table migration), which Eloquent's
            // create() does not read back without an explicit refresh().
            // Setting it here means factory-created models have a working
            // uuid immediately, matching how every consumer of this factory
            // uses it (e.g. building "/api/media/{uuid}/..." URLs in tests).
            'uuid' => (string) Str::uuid(),
            'original_name' => fake()->word().'.'.$extension,
            'extension' => $extension,
            'mime_type' => 'text/plain',
            'size' => strlen($content),
            'file_path' => $relativePath,
            'disk' => 'local',
            'sha256' => hash('sha256', $content),
            'created_by_id' => 1,
        ];
    }
}
