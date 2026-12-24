<?php

namespace App\Modules\Kernel\Messages\NotificationActions\Tests;

use App\Modules\Kernel\Users\Users\UsersModel;

class NotificationActionsEditServiceTest extends NotificationActionsTestCase
{
    public function test_can_edit_notification_action(): void
    {
        $fixture = $this->createNotificationActionFixture();

        // action_key is deliberately omitted — it's immutable (see
        // test_edit_silently_ignores_attempt_to_change_action_key below) and
        // isn't even a validated field on this endpoint.
        $payload = [
            'label' => 'Updated Label '.uniqid(),
            'module' => 'Updated Module '.uniqid(),
            'description' => 'Updated Description '.uniqid(),
            'is_active' => true,
            'is_subscribable' => true,
        ];

        $response = $this->putJson("/api/notification-actions/{$fixture->uuid}/edit", $payload);

        $response->assertStatus(200)
            ->assertJsonPath('data.action_key', $fixture->action_key)
            ->assertJsonPath('data.label', $payload['label'])
            ->assertJsonPath('data.module', $payload['module'])
            ->assertJsonPath('data.description', $payload['description'])
            ->assertJsonPath('data.is_active', $payload['is_active'])
            ->assertJsonPath('data.is_subscribable', $payload['is_subscribable'])
            ->assertJsonPath('data.updated_by_id', (int) UsersModel::DEVELOPER);

        $this->assertDatabaseHas('notification_actions', [
            'uuid' => $fixture->uuid,
            'action_key' => $fixture->action_key,
            'label' => $payload['label'],
            'module' => $payload['module'],
            'description' => $payload['description'],
            'is_active' => $payload['is_active'],
            'is_subscribable' => $payload['is_subscribable'],
        ]);
    }

    public function test_cannot_edit_notification_action_without_permission(): void
    {
        $fixture = $this->createNotificationActionFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->putJson("/api/notification-actions/{$fixture->uuid}/edit", []);

        $response->assertStatus(403);
    }

    public function test_edit_silently_ignores_attempt_to_change_action_key(): void
    {
        // action_key has no validation rule in NotificationActionsEditService,
        // so Validator::validated() strips it out before it ever reaches the
        // immutability check — the field is silently dropped, not rejected.
        // This test documents that real (slightly surprising) behavior.
        $fixture = $this->createNotificationActionFixture([
            'action_key' => 'original.key.'.uniqid(),
        ]);

        $response = $this->putJson("/api/notification-actions/{$fixture->uuid}/edit", [
            'action_key' => 'attempted.new.key',
            'label' => 'Whatever Label',
        ]);

        $response->assertStatus(200)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.action_key', $fixture->action_key);

        $this->assertDatabaseHas('notification_actions', [
            'uuid' => $fixture->uuid,
            'action_key' => $fixture->action_key,
        ]);
        $this->assertDatabaseMissing('notification_actions', [
            'action_key' => 'attempted.new.key',
        ]);
    }
}
