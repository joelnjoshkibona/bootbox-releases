<?php

namespace App\Modules\Kernel\Messages\Notifications\Tests;

use App\Modules\Kernel\Users\Users\UsersModel;

class NotificationsDeleteServiceTest extends NotificationsTestCase
{
    public function test_can_delete_notification(): void
    {
        $fixture = $this->createNotificationFixture();

        $response = $this->deleteJson("/api/notifications/{$fixture->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSoftDeleted('notifications', ['id' => $fixture->id]);
    }

    public function test_cannot_delete_notification_without_permission(): void
    {
        $fixture = $this->createNotificationFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->deleteJson("/api/notifications/{$fixture->uuid}/delete");

        $response->assertStatus(403);
    }

    public function test_developer_with_delete_any_can_delete_someone_elses_notification(): void
    {
        // DEVELOPER holds Notifications.deleteAny (SystemSeeder grants the
        // role every permission id in the table), so ownership is bypassed.
        $otherUser = UsersModel::factory()->create();
        $fixture = $this->createNotificationFixture(['recipient_user_id' => $otherUser->id]);

        $response = $this->deleteJson("/api/notifications/{$fixture->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSoftDeleted('notifications', ['id' => $fixture->id]);
    }

    /**
     * Regression coverage: NotificationsDeleteService's ownership check
     * must read recipient_user_id (the real FK), not a nonexistent
     * user_id — reading the missing attribute would always evaluate to
     * null, making $isOwner always false and narrowing delete down to
     * deleteAny holders only, even for a caller deleting their own
     * notification. These two tests use a purpose-built role holding
     * Notifications.delete but NOT Notifications.deleteAny (DEVELOPER
     * holds every permission, so it can't exercise this path).
     */
    public function test_owner_without_delete_any_can_delete_their_own_notification(): void
    {
        $owner = $this->actingAsUserWithPermissions([
            'Notifications.list', 'Notifications.view', 'Notifications.delete',
        ]);

        $fixture = $this->createNotificationFixture(['recipient_user_id' => $owner->id]);

        $response = $this->deleteJson("/api/notifications/{$fixture->uuid}/delete");

        $response->assertStatus(200)
            ->assertJson(['status' => true]);

        $this->assertSoftDeleted('notifications', ['id' => $fixture->id]);
    }

    public function test_non_owner_without_delete_any_cannot_delete_others_notification(): void
    {
        $this->actingAsUserWithPermissions([
            'Notifications.list', 'Notifications.view', 'Notifications.delete',
        ]);

        $fixture = $this->createNotificationFixture(['recipient_user_id' => (int) UsersModel::DEVELOPER]);

        $response = $this->deleteJson("/api/notifications/{$fixture->uuid}/delete");

        $response->assertStatus(403)
            ->assertJsonPath('message', __('messages.own_notifications_only'));

        $this->assertDatabaseHas('notifications', [
            'id' => $fixture->id,
            'deleted_at' => null,
        ]);
    }
}
