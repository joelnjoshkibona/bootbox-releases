<?php

namespace App\Modules\Kernel\Content\Media\Tests;

use Illuminate\Http\UploadedFile;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * A file attached in a form (FilePicker): any member may upload it with POST /media/attach and open what they uploaded,
 * without the Media library's own permissions. Another member's file stays closed without Media.view, and uploading into
 * the library itself (POST /media/create) still needs Media.create.
 */
class MediaAttachTest extends TestCase
{
    use WorksInOrganizations;

    public function test_a_member_without_media_rights_attaches_a_file_and_opens_their_own(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $viewer = $this->asMember($this->makeMember($org, 'viewer'), $org);

        $uuid = $this->post('/api/media/attach', ['file' => UploadedFile::fake()->image('photo.png', 20, 20)], $viewer)->assertCreated()->json('data.uuid');
        $this->getJson("/api/media/{$uuid}/info", $viewer)->assertOk();
        $this->get("/api/media/{$uuid}/download", $viewer)->assertOk();

        $this->post('/api/media/create', ['file' => UploadedFile::fake()->image('library.png', 20, 20)], $viewer)->assertForbidden();
    }

    public function test_someone_elses_file_stays_closed_without_media_view(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->asMember($this->makeMember($org, 'owner'), $org);
        $uuid = $this->post('/api/media/attach', ['file' => UploadedFile::fake()->image('contract.png', 20, 20)], $owner)->assertCreated()->json('data.uuid');

        $this->app['auth']->forgetGuards();
        $viewer = $this->asMember($this->makeMember($org, 'viewer'), $org);
        $this->getJson("/api/media/{$uuid}/info", $viewer)->assertForbidden();
        $this->get("/api/media/{$uuid}/download", $viewer)->assertForbidden();
    }
}
