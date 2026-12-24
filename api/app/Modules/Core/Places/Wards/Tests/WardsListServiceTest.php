<?php

namespace App\Modules\Core\Places\Wards\Tests;

class WardsListServiceTest extends WardsTestCase
{
    public function test_can_list_wards(): void
    {
        $f1 = $this->createWardFixture();
        $f2 = $this->createWardFixture();
        $f3 = $this->createWardFixture();

        $response = $this->getJson('/api/wards/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_cannot_list_wards_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/wards/list');

        $response->assertStatus(403);
    }

    public function test_cannot_bulk_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/wards/bulk-action', []);

        $response->assertStatus(403);
    }
}
