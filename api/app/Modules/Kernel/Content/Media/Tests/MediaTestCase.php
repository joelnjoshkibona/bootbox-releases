<?php

namespace App\Modules\Kernel\Content\Media\Tests;

use App\Modules\Kernel\Content\Media\MediaModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * Shared base for every generated Media test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture
 * builder below, so it is NOT protected from --force the way the split
 * *ServiceTest classes that extend it are.
 *
 * NOTE: `file` is a virtual, upload-only field (see MediaCreateService) —
 * it is never a real `media` table column. createMediumFixture() therefore
 * delegates to MediaModel::factory(), which (like a real upload) writes an
 * actual small file to the 'local' disk and points the row at it, rather
 * than trying to persist a literal 'file' column value (which would fail
 * with an unknown-column SQL error against the real schema).
 */
abstract class MediaTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        // Isolates every file write/read behind a temporary testing disk so
        // this suite never touches real storage/app/private files.
        Storage::fake('local');

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createMediumFixture(array $overrides = []): MediaModel
    {
        return MediaModel::factory()->create($overrides)->fresh();
    }
}
