<?php

namespace Tests\Feature;

use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * Two users' requests in one test are two users: the second request signs in with its own token, so it gets its
 * own permissions, never the first user's (Tests\TestCase::call() forgets the guards before a request with a token).
 */
class EachRequestSignsInItsOwnUserTest extends TestCase
{
    use WorksInOrganizations;

    public function test_a_viewer_after_an_owner_in_the_same_test_gets_the_viewers_answer(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeMember($org, 'owner');
        $viewer = $this->makeMember($org, 'viewer');

        $this->withHeaders($this->asMember($owner, $org))->getJson('/api/users/list')->assertOk();
        $this->assertSame($owner->id, auth()->id());

        $this->withHeaders($this->asMember($viewer, $org))->getJson('/api/users/list')->assertForbidden();
        $this->assertSame($viewer->id, auth()->id());

        $this->withHeaders($this->asMember($owner, $org))->getJson('/api/users/list')->assertOk();
    }
}
