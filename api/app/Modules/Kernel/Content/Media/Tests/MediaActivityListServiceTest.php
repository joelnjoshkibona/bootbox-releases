<?php

namespace App\Modules\Kernel\Content\Media\Tests;

class MediaActivityListServiceTest extends MediaTestCase
{
    public function test_can_view_medium_activity_history(): void
    {
        $fixture = $this->createMediumFixture();

        $response = $this->getJson("/api/media/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
