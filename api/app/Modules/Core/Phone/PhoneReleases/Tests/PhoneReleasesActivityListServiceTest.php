<?php

namespace App\Modules\Core\Phone\PhoneReleases\Tests;

class PhoneReleasesActivityListServiceTest extends PhoneReleasesTestCase
{
    public function test_can_view_phone_release_activity_history(): void
    {
        $fixture = $this->createPhoneReleaseFixture();

        $response = $this->getJson("/api/phone-releases/{$fixture->uuid}/activity");

        $response->assertStatus(200)->assertJson(['status' => true]);
        $this->assertContains('create', array_column((array) $response->json('data'), 'action')); // the record's own history, from its creation
    }
}
