<?php

namespace App\Modules\Kernel\Content\Media\Tests;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Platform\Models\BaseModel;
use App\Platform\Models\Concerns\HasMediaColumns;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MediaColumnsProbe extends BaseModel
{
    use HasMediaColumns;

    public const MEDIA = ['photo' => 'image'];

    protected $table = 'media_columns_probe';
}

/** a media column is stored as `<name>_media_id` and travels as `<name>`, the media's uuid; never the id. */
class HasMediaColumnsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('media_columns_probe', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('photo_media_id')->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('media_columns_probe');
        parent::tearDown();
    }

    public function test_the_uuid_in_is_stored_as_the_id_and_comes_out_as_the_uuid(): void
    {
        $media = MediaModel::factory()->create()->fresh();
        $row = MediaColumnsProbe::query()->create(['name' => 'Tea', 'photo' => $media->uuid]);

        $this->assertSame($media->id, (int) $row->fresh()->photo_media_id);
        $out = $row->fresh()->toArray();
        $this->assertSame($media->uuid, $out['photo']);
        $this->assertArrayNotHasKey('photo_media_id', $out);
        $this->assertSame($media->id, $row->mediaOf('photo')?->id);

        $row->update(['photo' => null]); // removed
        $this->assertNull($row->fresh()->photo_media_id);
        $this->assertNull($row->fresh()->toArray()['photo']);
    }
}
