<?php

namespace App\Modules\Kernel\Content\Statuses\Tests;

class StatusesActivityListServiceTest extends StatusesTestCase
{
    public function test_can_view_status_activity_history(): void
    {
        $fixture = $this->createStatusFixture();

        $response = $this->getJson("/api/statuses/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
