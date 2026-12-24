<?php

namespace App\Modules\Core\Phone\PhoneReleases\Tests;

class PhoneReleasesViewServiceTest extends PhoneReleasesTestCase
{
    public function test_can_view_phone_release(): void
    {
        $fixture = $this->createPhoneReleaseFixture();

        $response = $this->getJson("/api/phone-releases/{$fixture->uuid}/view");

        $response->assertStatus(200)
            ->assertJsonPath('data.uuid', $fixture->uuid)
            ->assertJsonPath('data.version', $fixture->version);
    }

    public function test_cannot_view_phone_release_without_permission(): void
    {
        $fixture = $this->createPhoneReleaseFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/phone-releases/{$fixture->uuid}/view");

        $response->assertStatus(403);
    }
}
