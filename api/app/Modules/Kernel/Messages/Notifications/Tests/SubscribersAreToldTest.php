<?php

namespace App\Modules\Kernel\Messages\Notifications\Tests;

use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Messages\Notifications\Services\NotificationDispatchService;
use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Bus;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * Whoever follows a notification is told when it fires: a user who subscribed, and each user holding a role that
 * subscribed, once each, on the channels the subscriptions chose, inside the organization it fired in.
 */
class SubscribersAreToldTest extends TestCase
{
    use WorksInOrganizations;

    private NotificationActionsModel $action;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake(); // the notifications are made; sending them is SendNotificationJob's own test
        $this->action = NotificationActionsModel::query()->create(['action_key' => 'stock.low', 'label' => 'Stock is low', 'module' => 'Notifications', 'is_active' => true, 'created_by_id' => UsersModel::SYSTEM]);
        foreach (['inapp', 'sms'] as $channel) {
            NotificationMappingsModel::query()->create(['notification_action_id' => $this->action->id, 'channel' => $channel, 'mailable_class' => 'App\\Stock\\LowStockMessage', 'is_active' => true, 'created_by_id' => UsersModel::SYSTEM]);
        }
    }

    private function follow(string $type, int $id, ?array $channels = null): void
    {
        NotificationSubscriptionsModel::query()->create(['notification_action_id' => $this->action->id, 'subscriber_type' => $type, 'subscriber_id' => $id, 'channels' => $channels, 'is_active' => true, 'created_by_id' => UsersModel::SYSTEM]);
    }

    /** @return array<int, list<string>> each recipient's channels */
    private function told(): array
    {
        return NotificationsModel::query()->where('notification_action_id', $this->action->id)->orderBy('channel')->get()
            ->groupBy('recipient_user_id')->map(fn ($rows) => $rows->pluck('channel')->all())->all();
    }

    public function test_a_user_and_the_holders_of_a_role_are_told_once_on_the_channels_chosen(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $amina = $this->makeUserIn($org, 'viewer');
        $omari = $this->makeUserIn($org, 'admin');
        $rehema = $this->makeUserIn($org, 'admin');
        $this->follow('user', $amina->id, ['sms']);
        $this->follow('role', MainRoles::idFor('admin'));
        $this->follow('user', $omari->id, ['inapp']); // also an admin: told once, on every channel

        CurrentOrganization::instance()->run($org, fn () => app(NotificationDispatchService::class)->dispatchToSubscribers('stock.low', ['item' => 'Rice']));

        $this->assertEquals([$amina->id => ['sms'], $omari->id => ['inapp', 'sms'], $rehema->id => ['inapp', 'sms']], $this->told());
    }

    public function test_another_organizations_holders_and_users_no_longer_active_are_not_told(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $other = $this->makeOrganization('Pwani Stores');
        $here = $this->makeUserIn($org, 'admin');
        $this->makeUserIn($other, 'admin');
        $gone = $this->makeUserIn($org, 'admin', userAttributes: ['status_id' => StatusesModel::INACTIVE]);
        $this->follow('role', MainRoles::idFor('admin'));

        CurrentOrganization::instance()->run($org, fn () => app(NotificationDispatchService::class)->dispatchToSubscribers('stock.low'));

        $this->assertSame([$here->id], array_keys($this->told()));
        $this->assertNotContains($gone->id, array_keys($this->told()));
    }
}
