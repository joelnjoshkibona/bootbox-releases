<?php

namespace App\Platform\Services\Tests;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * GET /api/list-counts/{module}?field=X -- allowlisted, location-scoped
 * grouped counts for any module list. See ListServiceTrait::listCounts()
 * (CONVENTIONS §20.5) for the scope rule this endpoint just serves.
 */
class ListCountsControllerTest extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    private function makeSubscription(array $overrides = []): NotificationSubscriptionsModel
    {
        return NotificationSubscriptionsModel::create(array_merge([
            'notification_action_id' => NotificationActionsModel::factory()->create(['is_subscribable' => true])->id,
            'subscriber_type' => 'user',
            'subscriber_id' => UsersModel::DEVELOPER,
            'location_id' => null,
            'channels' => ['test'],
            'is_active' => true,
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }

    private function makeNotification(array $overrides = []): NotificationsModel
    {
        return NotificationsModel::create(array_merge([
            'recipient_user_id' => 1,
            'recipient_email' => 'test'.uniqid().'@example.com',
            'notification_action_id' => null,
            'template_code' => 'Test TemplateCode '.uniqid(),
            'channel' => 'Test Ch'.uniqid(),
            'location_id' => null,
            'subject' => 'Test Subject '.uniqid(),
            'body_html' => 'Test BodyHtml '.uniqid(),
            'body_text' => 'Test BodyText '.uniqid(),
            'attachments_json' => 'Test AttachmentsJson '.uniqid(),
            'data' => ['test'],
            'status_id' => null,
            'dispatch_status' => 'Test Di'.uniqid(),
            'error_message' => 'Test ErrorMessage '.uniqid(),
            'attempt_count' => 1,
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }

    private function countsUrl(string $module, array $query): string
    {
        return '/api/list-counts/'.$module.'?'.http_build_query($query);
    }

    public function test_counts_group_an_allowed_field(): void
    {
        $active1 = $this->makeSubscription(['location_id' => 1, 'is_active' => true]);
        $active2 = $this->makeSubscription(['location_id' => 1, 'is_active' => true]);
        $inactive = $this->makeSubscription(['location_id' => 1, 'is_active' => false]);
        $ids = [$active1->id, $active2->id, $inactive->id];

        $response = $this->getJson($this->countsUrl('NotificationSubscriptions', [
            'field' => 'is_active',
            'filters' => ['id' => ['operator' => 'in', 'value' => $ids]],
        ]));

        $response->assertStatus(200);
        $counts = collect($response->json('data.data'))->pluck('count', 'value')->all();
        $this->assertEquals(2, $counts[1]);
        $this->assertEquals(1, $counts[0]);
        $this->assertFalse($response->json('data.meta.capped'));
    }

    public function test_counts_sum_to_the_list_total(): void
    {
        $active1 = $this->makeSubscription(['location_id' => 1, 'is_active' => true]);
        $active2 = $this->makeSubscription(['location_id' => 1, 'is_active' => true]);
        $inactive = $this->makeSubscription(['location_id' => 1, 'is_active' => false]);
        $ids = [$active1->id, $active2->id, $inactive->id];
        $filters = ['id' => ['operator' => 'in', 'value' => $ids]];

        $counted = $this->getJson($this->countsUrl('NotificationSubscriptions', [
            'field' => 'is_active',
            'filters' => $filters,
        ]))->json('data.data');

        $listTotal = $this->getJson('/api/notification-subscriptions/list?'.http_build_query(['filters' => $filters]))
            ->json('data.meta.total');

        $sum = array_sum(array_column($counted, 'count'));
        $this->assertEquals($listTotal, $sum);
    }

    public function test_a_field_that_is_not_countable_is_400(): void
    {
        $this->getJson($this->countsUrl('NotificationSubscriptions', ['field' => 'channels']))->assertStatus(400);
        $this->getJson($this->countsUrl('NotificationSubscriptions', ['field' => '']))->assertStatus(400);
        $this->getJson($this->countsUrl('NotificationSubscriptions', ['field' => 'action.name']))->assertStatus(400);
    }

    public function test_a_hidden_column_is_400_even_when_filterable(): void
    {
        $response = $this->getJson($this->countsUrl('Users', ['field' => 'password']));

        $response->assertStatus(400);
        $this->assertStringNotContainsString('$2y$', $response->getContent());
    }

    public function test_without_the_list_permission_it_is_403(): void
    {
        $this->actingAsUserWithoutPermission();

        $this->getJson($this->countsUrl('NotificationSubscriptions', ['field' => 'is_active']))
            ->assertStatus(403);
    }

    public function test_an_unknown_module_is_403(): void
    {
        $this->getJson($this->countsUrl('NoSuchModule', ['field' => 'id']))->assertStatus(403);
    }

    public function test_rows_outside_the_users_locations_are_not_counted(): void
    {
        $inLocation = $this->makeSubscription(['location_id' => 1]);
        $nullLocation = $this->makeSubscription(['location_id' => null]);
        $outOfLocation = $this->makeSubscription(['location_id' => 999999]);
        $ids = [$inLocation->id, $nullLocation->id, $outOfLocation->id];

        $response = $this->getJson($this->countsUrl('NotificationSubscriptions', [
            'field' => 'location_id',
            'filters' => ['id' => ['operator' => 'in', 'value' => $ids]],
        ]));

        $response->assertStatus(200);
        $values = array_column($response->json('data.data'), 'value');
        $this->assertContains(1, $values);
        $this->assertContains(null, $values);
        $this->assertNotContains(999999, $values);
    }

    public function test_the_modules_own_location_override_is_honored(): void
    {
        // notifications.channel is varchar(20) -- uniqid() alone (13 hex chars) fits.
        $uniqueChannel = 'ch'.uniqid();
        $notification = $this->makeNotification(['location_id' => 999999, 'channel' => $uniqueChannel]);

        $response = $this->getJson($this->countsUrl('Notifications', [
            'field' => 'channel',
            'filters' => ['id' => ['operator' => 'in', 'value' => [$notification->id]]],
        ]));

        $response->assertStatus(200);
        $counts = collect($response->json('data.data'))->firstWhere('value', $uniqueChannel);
        $this->assertNotNull($counts);
        $this->assertSame(1, $counts['count']);
    }

    public function test_high_cardinality_fields_are_capped(): void
    {
        $ids = [];
        for ($i = 0; $i < 51; $i++) {
            $ids[] = $this->makeSubscription(['location_id' => 1])->id;
        }

        $response = $this->getJson($this->countsUrl('NotificationSubscriptions', [
            'field' => 'notification_action_id',
            'filters' => ['id' => ['operator' => 'in', 'value' => $ids]],
        ]));

        $response->assertStatus(200);
        $this->assertCount(50, $response->json('data.data'));
        $this->assertTrue($response->json('data.meta.capped'));
    }

    public function test_a_non_array_filters_param_is_400(): void
    {
        $this->getJson($this->countsUrl('NotificationSubscriptions', ['field' => 'is_active', 'filters' => 'abc']))
            ->assertStatus(400);
    }
}
