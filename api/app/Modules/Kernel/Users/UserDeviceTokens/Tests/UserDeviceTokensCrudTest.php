<?php

namespace App\Modules\Kernel\Users\UserDeviceTokens\Tests;

use App\Modules\Kernel\Users\UserDeviceTokens\UserDeviceTokensModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Feature coverage for the UserDeviceTokens module.
 *
 * Unlike Users/LocationTypes, this is not a CRUD module — it has exactly
 * two action-trigger endpoints, both auth-only with no permission gate
 * (any authenticated user manages only their own push subscriptions):
 *
 *  - POST   /api/device-tokens/register — upserts a web-push or native
 *    (Android/iOS FCM) subscription, matched by endpoint (web) or token
 *    (native), reviving a soft-deleted row if one matches.
 *  - DELETE /api/device-tokens/remove — deactivates (is_active = false)
 *    the caller's own active subscription; it does not soft-delete the
 *    row and never touches another user's tokens.
 *
 * There are no list/view/edit/delete/delete-check routes for this module.
 */
class UserDeviceTokensCrudTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    public function test_can_register_web_push_subscription(): void
    {
        $payload = [
            'endpoint' => 'https://push.example.com/sub/abc123',
            'p256dh' => 'p256dh-key-value',
            'auth' => 'auth-key-value',
            'platform' => 'web',
            'device_name' => 'Chrome on Linux',
        ];

        $response = $this->postJson('/api/device-tokens/register', $payload);

        $response->assertStatus(200)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.platform', 'web')
            ->assertJsonPath('data.endpoint', $payload['endpoint'])
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('user_device_tokens', [
            'user_id' => UsersModel::DEVELOPER,
            'endpoint' => $payload['endpoint'],
            'platform' => 'web',
            'is_active' => 1,
            'created_by_id' => UsersModel::DEVELOPER,
        ]);
    }

    public function test_can_register_native_android_token(): void
    {
        $payload = [
            'token' => 'fcm-token-xyz-789',
            'platform' => 'android',
            'device_name' => 'Pixel 8',
        ];

        $response = $this->postJson('/api/device-tokens/register', $payload);

        $response->assertStatus(200)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.platform', 'android')
            ->assertJsonPath('data.token', $payload['token']);

        $this->assertDatabaseHas('user_device_tokens', [
            'user_id' => UsersModel::DEVELOPER,
            'token' => $payload['token'],
            'platform' => 'android',
        ]);
    }

    public function test_reregistering_same_endpoint_updates_existing_row_instead_of_duplicating(): void
    {
        $endpoint = 'https://push.example.com/sub/repeat';

        $first = $this->postJson('/api/device-tokens/register', [
            'endpoint' => $endpoint,
            'p256dh' => 'key-1',
            'auth' => 'auth-1',
            'platform' => 'web',
            'device_name' => 'First Device Name',
        ]);
        $first->assertStatus(200);
        $firstId = $first->json('data.id');

        $second = $this->postJson('/api/device-tokens/register', [
            'endpoint' => $endpoint,
            'p256dh' => 'key-2',
            'auth' => 'auth-2',
            'platform' => 'web',
            'device_name' => 'Second Device Name',
        ]);
        $second->assertStatus(200);

        $this->assertSame($firstId, $second->json('data.id'));
        $this->assertSame(1, UserDeviceTokensModel::where('endpoint', $endpoint)->count());

        $this->assertDatabaseHas('user_device_tokens', [
            'id' => $firstId,
            'endpoint' => $endpoint,
            'p256dh' => 'key-2',
            'device_name' => 'Second Device Name',
            'updated_by_id' => UsersModel::DEVELOPER,
        ]);
    }

    public function test_reregistering_a_soft_deleted_token_revives_it(): void
    {
        $token = UserDeviceTokensModel::factory()->inactive()->create([
            'user_id' => UsersModel::DEVELOPER,
            'endpoint' => 'https://push.example.com/sub/revive',
        ]);
        $token->delete();
        $this->assertSoftDeleted('user_device_tokens', ['id' => $token->id]);

        $response = $this->postJson('/api/device-tokens/register', [
            'endpoint' => 'https://push.example.com/sub/revive',
            'p256dh' => 'new-key',
            'auth' => 'new-auth',
            'platform' => 'web',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $token->id);

        $this->assertDatabaseHas('user_device_tokens', [
            'id' => $token->id,
            'deleted_at' => null,
            'is_active' => 1,
        ]);
    }

    public function test_can_remove_own_active_token_by_endpoint(): void
    {
        $token = UserDeviceTokensModel::factory()->create([
            'user_id' => UsersModel::DEVELOPER,
            'endpoint' => 'https://push.example.com/sub/remove-me',
        ]);

        $response = $this->deleteJson('/api/device-tokens/remove', [
            'endpoint' => $token->endpoint,
        ]);

        $response->assertStatus(200)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.removed', true);

        $this->assertDatabaseHas('user_device_tokens', [
            'id' => $token->id,
            'is_active' => 0,
        ]);

        // Removal is a soft toggle (is_active=false), not a soft delete —
        // the row itself must remain intact.
        $this->assertDatabaseHas('user_device_tokens', [
            'id' => $token->id,
            'deleted_at' => null,
        ]);
    }

    public function test_can_remove_own_active_token_by_native_token(): void
    {
        $token = UserDeviceTokensModel::factory()->native('ios')->create([
            'user_id' => UsersModel::DEVELOPER,
        ]);

        $response = $this->deleteJson('/api/device-tokens/remove', [
            'token' => $token->token,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.removed', true);

        $this->assertDatabaseHas('user_device_tokens', [
            'id' => $token->id,
            'is_active' => 0,
        ]);
    }

    public function test_removing_unknown_token_reports_not_removed(): void
    {
        $response = $this->deleteJson('/api/device-tokens/remove', [
            'endpoint' => 'https://push.example.com/sub/does-not-exist',
        ]);

        $response->assertStatus(200)
            ->assertJson(['status' => true])
            ->assertJsonPath('data.removed', false)
            ->assertJsonPath('message', 'Token not found');
    }

    public function test_remove_is_scoped_to_authenticated_user_and_cannot_deactivate_anothers_token(): void
    {
        $otherUser = UsersModel::factory()->create();
        $othersToken = UserDeviceTokensModel::factory()->create([
            'user_id' => $otherUser->id,
            'endpoint' => 'https://push.example.com/sub/not-yours',
        ]);

        // Authenticated as the seeded developer (id 2), not $otherUser.
        $response = $this->deleteJson('/api/device-tokens/remove', [
            'endpoint' => $othersToken->endpoint,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.removed', false);

        $this->assertDatabaseHas('user_device_tokens', [
            'id' => $othersToken->id,
            'is_active' => 1,
        ]);
    }

    public function test_removing_an_already_inactive_token_reports_not_removed(): void
    {
        $token = UserDeviceTokensModel::factory()->inactive()->create([
            'user_id' => UsersModel::DEVELOPER,
            'endpoint' => 'https://push.example.com/sub/already-inactive',
        ]);

        $response = $this->deleteJson('/api/device-tokens/remove', [
            'endpoint' => $token->endpoint,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.removed', false);
    }
}
