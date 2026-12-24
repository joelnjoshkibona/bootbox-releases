<?php

namespace App\Modules\Core\Work\Dashboard\Tests;

use App\Modules\Core\Work\Dashboard\DashboardController;
use App\Modules\Kernel\System\Logs\ErrorLogsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * The dashboard showed activity and error feeds to every signed-in user,
 * regardless of whether they held Logs.list -- the same row-level data
 * /api/logs/activity and /api/logs/errors already gate behind that
 * permission. The four chart widgets (notifications/queue daily, channel
 * split, queue status) similarly had no permission check at all beyond
 * plain auth:sanctum, even though the underlying data belongs to
 * Notifications.list / QueueManager.list. Aggregate summary counts
 * (users/access/notifications/queue cards) are a deliberate exception --
 * they stay visible to every signed-in user; only the row-level feeds and
 * the four widgets are gated here.
 *
 * @see DashboardController::stats()
 */
class DashboardStatsFeedsTest extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        ErrorLogsModel::create([
            'request_id' => 'plan036-req',
            'module' => 'Plan036',
            'action' => 'probe',
            'message' => 'probe message',
            'stack_trace' => 'none',
        ]);
    }

    public function test_developer_sees_a_recent_error_with_no_url_key(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $response = $this->getJson('/api/dashboard/stats');

        $response->assertStatus(200);
        $errors = $response->json('data.recent_errors');
        $this->assertNotEmpty($errors);

        $entry = $errors[0];
        $this->assertArrayHasKey('module', $entry);
        $this->assertArrayHasKey('action', $entry);
        $this->assertArrayHasKey('message', $entry);
        $this->assertArrayHasKey('occurred_at', $entry);
        $this->assertArrayNotHasKey('url', $entry);
    }

    public function test_a_permission_less_user_sees_empty_activity_and_error_feeds(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/dashboard/stats');

        $response->assertStatus(200)
            ->assertJsonPath('data.recent_activity', [])
            ->assertJsonPath('data.recent_errors', []);
    }

    public function test_a_permission_less_user_is_refused_every_widget(): void
    {
        $this->actingAsUserWithoutPermission();

        foreach ([
            '/api/dashboard/widgets/notifications-daily',
            '/api/dashboard/widgets/queue-daily',
            '/api/dashboard/widgets/notification-channels',
            '/api/dashboard/widgets/queue-status',
        ] as $endpoint) {
            $this->getJson($endpoint)->assertStatus(403);
        }
    }

    public function test_developer_can_reach_every_widget(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        foreach ([
            '/api/dashboard/widgets/notifications-daily',
            '/api/dashboard/widgets/queue-daily',
            '/api/dashboard/widgets/notification-channels',
            '/api/dashboard/widgets/queue-status',
        ] as $endpoint) {
            $this->getJson($endpoint)->assertStatus(200);
        }
    }
}
