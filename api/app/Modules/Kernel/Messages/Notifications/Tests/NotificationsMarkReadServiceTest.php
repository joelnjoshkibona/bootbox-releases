<?php

namespace App\Modules\Kernel\Messages\Notifications\Tests;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

class NotificationsMarkReadServiceTest extends NotificationsTestCase
{
    public function test_can_mark_own_notification_as_read(): void
    {
        $fixture = $this->createNotificationFixture([
            'recipient_user_id' => (int) UsersModel::DEVELOPER,
            'read_at' => null,
            'status_id' => StatusesModel::PENDING,
        ]);

        $response = $this->putJson("/api/notifications/{$fixture->uuid}/mark-read");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertNotNull($response->json('data.read_at'));

        // "read" transitions status_id to the generic Active status, not a
        // Notifications-specific "Read" status row.
        $this->assertDatabaseHas('notifications', [
            'uuid' => $fixture->uuid,
            'status_id' => (int) StatusesModel::ACTIVE,
        ]);
    }

    public function test_marking_already_read_notification_is_idempotent(): void
    {
        $fixture = $this->createNotificationFixture([
            'recipient_user_id' => (int) UsersModel::DEVELOPER,
            'read_at' => now()->subHour(),
        ]);

        $response = $this->putJson("/api/notifications/{$fixture->uuid}/mark-read");

        $response->assertStatus(200)
            ->assertJsonPath('message', __('messages.notification_already_read'));
    }

    public function test_cannot_mark_another_users_notification_as_read(): void
    {
        $otherUser = UsersModel::factory()->create();
        $fixture = $this->createNotificationFixture([
            'recipient_user_id' => $otherUser->id,
            'read_at' => null,
        ]);

        $response = $this->putJson("/api/notifications/{$fixture->uuid}/mark-read");

        $response->assertStatus(403);

        $this->assertDatabaseHas('notifications', [
            'uuid' => $fixture->uuid,
            'read_at' => null,
        ]);
    }

    public function test_can_get_unread_count_for_authenticated_user(): void
    {
        $developerId = (int) UsersModel::DEVELOPER;

        $this->createNotificationFixture(['recipient_user_id' => $developerId, 'channel' => 'inapp', 'read_at' => null]);
        $this->createNotificationFixture(['recipient_user_id' => $developerId, 'channel' => 'inapp', 'read_at' => null]);
        $this->createNotificationFixture(['recipient_user_id' => $developerId, 'channel' => 'inapp', 'read_at' => now()]);

        // Someone else's unread notification must not be counted.
        $otherUser = UsersModel::factory()->create();
        $this->createNotificationFixture(['recipient_user_id' => $otherUser->id, 'channel' => 'inapp', 'read_at' => null]);

        // Nor an email or push row (the bell reads in-app rows only), nor another organization's.
        $this->createNotificationFixture(['recipient_user_id' => $developerId, 'channel' => 'email', 'read_at' => null]);
        $other = CurrentOrganization::instance()->outside(fn () => LocationsModel::factory()->root()->create(['name' => 'Elsewhere']));
        $this->createNotificationFixture(['recipient_user_id' => $developerId, 'channel' => 'inapp', 'location_id' => $other->id, 'read_at' => null]);

        $response = $this->getJson('/api/my-notifications/unread-count');

        $response->assertStatus(200)
            ->assertJsonPath('data.count', 2);
    }

    public function test_the_bell_shows_the_icon_its_sender_named(): void
    {
        $developerId = (int) UsersModel::DEVELOPER;
        $this->createNotificationFixture(['recipient_user_id' => $developerId, 'channel' => 'inapp', 'subject' => 'Truck left', 'data' => ['icon' => 'Truck']]);
        $this->createNotificationFixture(['recipient_user_id' => $developerId, 'channel' => 'inapp', 'subject' => 'Odd', 'data' => ['icon' => '<script>']]);

        $rows = collect($this->getJson('/api/my-notifications')->assertOk()->json('data'))->keyBy('title');
        $this->assertSame('Truck', $rows['Truck left']['icon']);
        $this->assertNull($rows['Odd']['icon']); // not an icon's name: the bell's own
    }
}
