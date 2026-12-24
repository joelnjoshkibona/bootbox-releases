<?php

namespace App\Modules\Kernel\Messages\NotificationMappings\Tests;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

class NotificationMappingsEditServiceTest extends NotificationMappingsTestCase
{
    public function test_can_edit_notification_mapping(): void
    {
        // notification_action_id/channel are intentionally NOT part of this
        // payload — they have no validation rule in EditService (see
        // test_edit_silently_ignores_attempt_to_change_action_and_channel
        // below) and are immutable by design. Only mailable_class/is_active
        // are actually editable.
        $fixture = $this->createNotificationMappingFixture([
            'mailable_class' => 'App\\Modules\\Kernel\\Messages\\Notifications\\Mail\\OriginalMail',
            'is_active' => true,
        ]);

        $response = $this->putJson("/api/notification-mappings/{$fixture->uuid}/edit", [
            'mailable_class' => 'App\\Modules\\Kernel\\Messages\\Notifications\\Mail\\UpdatedMail',
            'is_active' => false,
        ]);

        $response->assertStatus(200)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.mailable_class', 'App\\Modules\\Kernel\\Messages\\Notifications\\Mail\\UpdatedMail')
            ->assertJsonPath('data.is_active', false)
            ->assertJsonPath('data.updated_by_id', (int) UsersModel::DEVELOPER)
            ->assertJsonPath('data.action.id', $fixture->notification_action_id);

        $this->assertDatabaseHas('notification_mappings', [
            'uuid' => $fixture->uuid,
            'mailable_class' => 'App\\Modules\\Kernel\\Messages\\Notifications\\Mail\\UpdatedMail',
            'is_active' => false,
        ]);
    }

    /**
     * notification_action_id and channel have no validation rule in
     * NotificationMappingsEditService::validateData(), so
     * Validator::validated() strips them out before protectImmutableFields()
     * ever sees them — the fields are silently dropped, not rejected with a
     * 422. This documents that real (slightly surprising) behavior,
     * mirroring the equivalent action_key test on the NotificationActions
     * module. Do not "fix" this without a deliberate product decision.
     */
    public function test_edit_silently_ignores_attempt_to_change_action_and_channel(): void
    {
        $originalAction = NotificationActionsModel::create([
            'action_key' => 'edit.immutable.original.'.uniqid(),
            'label' => 'Original Action',
            'module' => 'Test',
            'is_active' => true,
            'created_by_id' => UsersModel::SYSTEM,
        ]);
        $otherAction = NotificationActionsModel::create([
            'action_key' => 'edit.immutable.other.'.uniqid(),
            'label' => 'Other Action',
            'module' => 'Test',
            'is_active' => true,
            'created_by_id' => UsersModel::SYSTEM,
        ]);

        $mapping = NotificationMappingsModel::factory()->create([
            'notification_action_id' => $originalAction->id,
            'channel' => 'inapp',
        ]);

        $response = $this->putJson("/api/notification-mappings/{$mapping->uuid}/edit", [
            'notification_action_id' => $otherAction->id,
            'channel' => 'sms',
            'mailable_class' => 'App\\Modules\\Kernel\\Messages\\Notifications\\Mail\\StillOriginalMail',
        ]);

        $response->assertStatus(200)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.notification_action_id', $originalAction->id)
            ->assertJsonPath('data.channel', 'inapp');

        $this->assertDatabaseHas('notification_mappings', [
            'uuid' => $mapping->uuid,
            'notification_action_id' => $originalAction->id,
            'channel' => 'inapp',
        ]);
    }

    public function test_cannot_edit_notification_mapping_without_permission(): void
    {
        $fixture = $this->createNotificationMappingFixture();
        $this->actingAsUserWithoutPermission();

        $response = $this->putJson("/api/notification-mappings/{$fixture->uuid}/edit", []);

        $response->assertStatus(403);
    }
}
