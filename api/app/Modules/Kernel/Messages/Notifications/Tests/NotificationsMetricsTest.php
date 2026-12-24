<?php

namespace App\Modules\Kernel\Messages\Notifications\Tests;

use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationsListService;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationsMetrics;

/**
 * "One named metric = one server-side method" worked example. See
 * CONVENTIONS §20.5 and SHELL/docs/backend/list-views.md.
 */
class NotificationsMetricsTest extends NotificationsTestCase
{
    public function test_pending_is_queued_plus_sending_and_failed_is_failed_plus_bounced(): void
    {
        $ids = [
            $this->createNotificationFixture(['dispatch_status' => 'queued'])->id,
            $this->createNotificationFixture(['dispatch_status' => 'sending'])->id,
            $this->createNotificationFixture(['dispatch_status' => 'sent'])->id,
            $this->createNotificationFixture(['dispatch_status' => 'sent'])->id,
            $this->createNotificationFixture(['dispatch_status' => 'failed'])->id,
            $this->createNotificationFixture(['dispatch_status' => 'bounced'])->id,
        ];

        $summary = NotificationsMetrics::dispatchSummary(NotificationsModel::query()->whereIn('id', $ids));

        $this->assertEquals([
            'total' => 6,
            'pending' => 2,
            'sent' => 2,
            'failed' => 2,
        ], $summary);
    }

    public function test_the_summary_follows_the_scope_it_is_given(): void
    {
        // notifications.channel is varchar(20) -- uniqid() alone (13 hex chars) fits.
        $channel = 'ch'.uniqid();
        $this->createNotificationFixture(['channel' => $channel, 'dispatch_status' => 'sent']);
        $this->createNotificationFixture(['channel' => $channel, 'dispatch_status' => 'failed']);
        $this->createNotificationFixture(['dispatch_status' => 'sent']);

        $scoped = app(NotificationsListService::class)->scopedQuery(NotificationsModel::query(), [
            'filters' => ['channel' => ['operator' => 'eq', 'value' => $channel]],
        ]);

        $summary = NotificationsMetrics::dispatchSummary($scoped);

        $this->assertSame(2, $summary['total']);
    }

    public function test_the_stats_endpoint_uses_the_same_definitions(): void
    {
        $this->createNotificationFixture(['dispatch_status' => 'queued']);
        $this->createNotificationFixture(['dispatch_status' => 'sent']);
        $this->createNotificationFixture(['dispatch_status' => 'failed']);

        $expected = NotificationsMetrics::dispatchSummary(NotificationsModel::query());

        $response = $this->getJson('/api/notifications/stats');
        $response->assertStatus(200);

        $this->assertSame($expected['total'], $response->json('data.total'));
        $this->assertSame($expected['pending'], $response->json('data.pending'));
        $this->assertSame($expected['sent'], $response->json('data.sent'));
        $this->assertSame($expected['failed'], $response->json('data.failed'));
    }
}
