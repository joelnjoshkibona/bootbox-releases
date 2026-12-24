<?php

namespace App\Modules\Core\Phone\PhoneReleases\Tests;

class PhoneReleasesListServiceTest extends PhoneReleasesTestCase
{
    public function test_can_list_phone_releases(): void
    {
        $f1 = $this->createPhoneReleaseFixture();
        $f2 = $this->createPhoneReleaseFixture();
        $f3 = $this->createPhoneReleaseFixture();

        $response = $this->getJson('/api/phone-releases/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_cannot_list_phone_releases_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/phone-releases/list');

        $response->assertStatus(403);
    }

    public function test_cannot_bulk_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/phone-releases/bulk-action', []);

        $response->assertStatus(403);
    }
}
