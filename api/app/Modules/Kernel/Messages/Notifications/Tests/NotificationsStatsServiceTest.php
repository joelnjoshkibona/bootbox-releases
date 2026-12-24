<?php

namespace App\Modules\Kernel\Messages\Notifications\Tests;

use App\Modules\Kernel\Content\Statuses\StatusesModel;

class NotificationsStatsServiceTest extends NotificationsTestCase
{
    public function test_can_get_notification_stats(): void
    {
        $this->createNotificationFixture(['status_id' => StatusesModel::PENDING]);
        $this->createNotificationFixture(['status_id' => StatusesModel::PENDING]);
        $this->createNotificationFixture(['status_id' => StatusesModel::ACTIVE]);

        $response = $this->getJson('/api/notifications/stats');

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertGreaterThanOrEqual(3, $response->json('data.total'));

        $byStatus = collect($response->json('data.by_status'))->keyBy('status_id');
        $this->assertTrue($byStatus->has((int) StatusesModel::PENDING));
        $this->assertGreaterThanOrEqual(2, $byStatus[(int) StatusesModel::PENDING]['total']);
    }

    public function test_cannot_get_notification_stats_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/notifications/stats');

        $response->assertStatus(403);
    }
}
