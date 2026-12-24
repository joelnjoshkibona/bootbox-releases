<?php

namespace App\Modules\Kernel\Messages\NotificationActions\Tests;

use App\Modules\Kernel\Messages\NotificationActions\Services\NotificationActionsCreateService;
use Illuminate\Validation\ValidationException;

/**
 * NotificationActionsCreateService IS routed (`POST /notification-actions/create`,
 * gated `NotificationActions.create`) -- a deliberate developer-only authoring
 * convenience, unlike delete/deleteCheck/bulk-action which stay unrouted for
 * the reason documented at the top of Routes/api.php (a UI-created action_key
 * produces an orphaned record no code ever dispatches; deleting one silently
 * breaks whatever already calls it). Most tests here call the Service
 * directly since that's simpler for validation-focused cases;
 * test_create_route_works_over_http and test_cannot_create_notification_action_without_permission
 * cover the actual HTTP route + permission gate.
 */
class NotificationActionsCreateServiceTest extends NotificationActionsTestCase
{
    public function test_can_create_notification_action_via_service(): void
    {
        $payload = [
            'action_key' => 'test.action.'.uniqid(),
            'label' => 'Test Label',
            'module' => 'Test',
            'description' => 'Test description',
            'is_active' => true,
            'is_subscribable' => true,
        ];

        $result = app(NotificationActionsCreateService::class)->execute($payload);

        $this->assertTrue($result['status']);
        $this->assertEquals(201, $result['code']);
        $this->assertEquals($payload['action_key'], $result['data']['action_key']);
        $this->assertNotEmpty($result['data']['uuid']);

        $this->assertDatabaseHas('notification_actions', ['action_key' => $payload['action_key']]);
    }

    public function test_create_notification_action_rejects_duplicate_action_key(): void
    {
        // Must be dot-notation-compliant, or the regex validation added
        // alongside the create route rejects it before ever reaching the
        // duplicate-key check this test is actually exercising -- the
        // fixture's own default ('Test ActionKey ' . uniqid()) isn't.
        $fixture = $this->createNotificationActionFixture(['action_key' => 'test.duplicate.key.'.uniqid()]);

        $result = app(NotificationActionsCreateService::class)->execute([
            'action_key' => $fixture->action_key,
            'label' => 'Whatever Label',
        ]);

        $this->assertFalse($result['status']);
        $this->assertEquals(422, $result['code']);
        $this->assertStringContainsString('already exists', $result['message']);
    }

    public function test_create_notification_action_rejects_a_key_not_in_dot_notation(): void
    {
        $this->expectException(ValidationException::class);

        app(NotificationActionsCreateService::class)->execute([
            'action_key' => 'Not A Valid Key',
            'label' => 'Bad Key',
        ]);
    }

    public function test_create_route_works_over_http(): void
    {
        $payload = [
            'action_key' => 'test.http.'.uniqid(),
            'label' => 'HTTP Created Action',
        ];

        $response = $this->postJson('/api/notification-actions/create', $payload);

        $response->assertStatus(201)
            ->assertJsonPath('data.action_key', $payload['action_key']);

        $this->assertDatabaseHas('notification_actions', ['action_key' => $payload['action_key']]);
    }

    public function test_cannot_create_notification_action_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->postJson('/api/notification-actions/create', [
            'action_key' => 'test.forbidden.'.uniqid(),
            'label' => 'Forbidden',
        ]);

        $response->assertStatus(403);
    }
}
