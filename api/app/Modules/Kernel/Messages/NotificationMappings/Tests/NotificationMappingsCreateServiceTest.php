<?php

namespace App\Modules\Kernel\Messages\NotificationMappings\Tests;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

class NotificationMappingsCreateServiceTest extends NotificationMappingsTestCase
{
    public function test_can_create_notification_mapping(): void
    {
        $payload = [
            'notification_action_id' => NotificationActionsModel::factory()->create()->id,
            'mailable_class' => 'Test MailableClass '.uniqid(),
            // Must be a real NotificationChannel enum value — 'channel' is
            // validated with Rule::enum(NotificationChannel::class).
            'channel' => 'sms',
            'is_active' => true,
        ];

        $response = $this->postJson('/api/notification-mappings/create', $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.notification_action_id', $payload['notification_action_id'])
            ->assertJsonPath('data.mailable_class', $payload['mailable_class'])
            ->assertJsonPath('data.channel', $payload['channel'])
            ->assertJsonPath('data.is_active', $payload['is_active'])
            ->assertJsonPath('data.created_by_id', (int) UsersModel::DEVELOPER)
            // 'action' is the hand-authored relation name on NotificationMappingsModel
            // (not the generator's auto-derived 'notificationAction') — this key
            // staying 'action' in the JSON payload is load-bearing for the frontend.
            ->assertJsonPath('data.action.id', $payload['notification_action_id']);

        $this->assertDatabaseHas('notification_mappings', ['notification_action_id' => $payload['notification_action_id']]);
    }

    public function test_create_rejects_duplicate_action_and_channel_combination(): void
    {
        $action = NotificationActionsModel::create([
            'action_key' => 'order.duplicate.'.uniqid(),
            'label' => 'Order Duplicate Test',
            'module' => 'Orders',
            'is_active' => true,
            'created_by_id' => UsersModel::SYSTEM,
        ]);

        NotificationMappingsModel::create([
            'notification_action_id' => $action->id,
            'mailable_class' => 'App\\Modules\\Kernel\\Messages\\Notifications\\Mail\\FirstMail',
            'channel' => 'email',
            'is_active' => true,
            'created_by_id' => UsersModel::DEVELOPER,
        ]);

        $response = $this->postJson('/api/notification-mappings/create', [
            'notification_action_id' => $action->id,
            'mailable_class' => 'App\\Modules\\Kernel\\Messages\\Notifications\\Mail\\DuplicateMail',
            'channel' => 'email',
        ]);

        $response->assertStatus(422)
            ->assertJson(['status' => false]);

        $this->assertStringContainsString('already exists', $response->json('message'));

        $this->assertEquals(
            1,
            NotificationMappingsModel::where('notification_action_id', $action->id)
                ->where('channel', 'email')
                ->count()
        );
    }

    public function test_cannot_create_notification_mapping_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/notification-mappings/create', []);

        $response->assertStatus(403);
    }
}
