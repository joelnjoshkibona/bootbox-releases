<?php

namespace App\Modules\Core\Phone\PhoneReleases\Tests;

class PhoneReleasesDeleteServiceTest extends PhoneReleasesTestCase
{
    public function test_can_delete_phone_release(): void
    {
        $fixture = $this->createPhoneReleaseFixture();

        $response = $this->deleteJson("/api/phone-releases/{$fixture->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        // PhoneReleasesDeleteService intentionally force-deletes (see its
        // process()/beforeDelete() docblocks): a "deleted" release must not
        // keep serving downloads via the public download/update-check
        // endpoints, and the APK/OTA media rows are cleaned up alongside it.
        // The model still has SoftDeletes, but this module bypasses the
        // trash bin, so the row is gone outright rather than soft-deleted.
        $this->assertDatabaseMissing('phone_releases', ['id' => $fixture->id]);
    }

    public function test_cannot_delete_phone_release_without_permission(): void
    {
        $fixture = $this->createPhoneReleaseFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->deleteJson("/api/phone-releases/{$fixture->uuid}/delete");

        $response->assertStatus(403);
    }
}
