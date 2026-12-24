<?php

namespace App\Modules\Kernel\Content\Statuses\Tests;

class StatusesListServiceTest extends StatusesTestCase
{
    public function test_can_list_statuses(): void
    {
        $f1 = $this->createStatusFixture();
        $f2 = $this->createStatusFixture();
        $f3 = $this->createStatusFixture();

        $response = $this->getJson('/api/statuses/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_cannot_list_statuses_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/statuses/list');

        $response->assertStatus(403);
    }
}
