<?php

namespace App\Modules\Core\Phone\PhoneReleases\Tests;

class PhoneReleasesDeleteCheckServiceTest extends PhoneReleasesTestCase
{
    public function test_delete_check_reports_no_blocking_relationships(): void
    {
        $fixture = $this->createPhoneReleaseFixture();

        $response = $this->getJson("/api/phone-releases/{$fixture->uuid}/delete/check");

        $response->assertStatus(200)
            ->assertJsonPath('data.can_delete', true);
    }
}
