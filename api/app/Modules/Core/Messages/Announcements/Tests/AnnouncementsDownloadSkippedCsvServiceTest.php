<?php

namespace App\Modules\Core\Messages\Announcements\Tests;

/**
 * AnnouncementsDownloadSkippedCsvService has no generated counterpart (see the
 * module's grounding dossier, §1.5.10) — entirely hand-ported. Only the
 * "nothing available" path is covered here; the "skipped rows CSV present"
 * path requires a real AnnouncementCsvDispatchJob run to populate
 * csv_skipped_media_id, which is out of scope for this HTTP-surface suite
 * (Queue::fake() elsewhere in this module deliberately never executes that
 * job's body).
 */
class AnnouncementsDownloadSkippedCsvServiceTest extends AnnouncementsTestCase
{
    public function test_download_skipped_csv_returns_404_when_none_available(): void
    {
        $announcement = $this->createAnnouncementFixture();

        $response = $this->getJson("/api/announcements/{$announcement->uuid}/skipped-csv");

        $response->assertStatus(404)
            ->assertJson(['status' => false]);
    }

    public function test_cannot_download_skipped_csv_without_permission(): void
    {
        $announcement = $this->createAnnouncementFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson("/api/announcements/{$announcement->uuid}/skipped-csv");

        $response->assertStatus(403);
    }
}
