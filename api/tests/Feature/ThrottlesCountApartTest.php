<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * Each throttled route counts on its own. A bare `throttle:N,M` counts by the user alone, so every such route shared
 * one counter: a user busy in a picker (/select) had their photo upload (/media/attach, 30 a minute) refused.
 */
class ThrottlesCountApartTest extends TestCase
{
    use WorksInOrganizations;

    public function test_a_busy_picker_does_not_use_up_uploads(): void
    {
        Storage::fake('local');
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);
        for ($i = 0; $i < 31; $i++) {
            $this->getJson('/api/select/locations?search=Ki', $as)->assertOk();
        }
        $this->post('/api/media/attach', ['file' => UploadedFile::fake()->image('shelf.png')], $as + ['Accept' => 'application/json'])->assertCreated();
    }
}
