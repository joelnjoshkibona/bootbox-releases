<?php

namespace App\Modules\Kernel\Places\Locations\Tests;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Messages\NotificationSubscriptions\NotificationSubscriptionsModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\Locations\Services\LocationContextService;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\ListServiceTrait;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Location scoping has only ever reached list and export queries. Every
 * generated view/edit/delete/deleteCheck fetches its record by uuid with no
 * scope, so a record outside the acting user's assigned locations is
 * missing from their list but still fully readable, editable and deletable
 * by uuid. Hand-written endpoints repeated the gap: UserLocations'
 * manage-roles/manage-permissions and the shared activity-history endpoint.
 *
 * `app(LocationContextService::class)->applyRecordScope()` closes it: same consolidated
 * location set (assigned + descendants) and the same NULL rule as the
 * sibling list service already uses, so a fetch behaves exactly like the
 * list it's paired with — just for one record instead of many. An
 * out-of-scope uuid is "not found", the same as a genuinely missing one.
 *
 * @see app(LocationContextService::class)->applyRecordScope()
 */
class RecordLocationScopeTest extends TestCase
{
    private function devLocationId(): int
    {
        return (int) UserLocationsModel::where('user_id', UsersModel::DEVELOPER)->value('location_id');
    }

    private function foreignLocationId(): int
    {
        return LocationsModel::factory()->root()->create()->id;
    }

    private function userLocationAt(int $locationId, array $overrides = []): UserLocationsModel
    {
        return UserLocationsModel::create(array_merge([
            'user_id' => UsersModel::factory()->create()->id,
            'location_id' => $locationId,
            'role_id' => RolesModel::factory()->create()->id,
            'is_primary' => true,
            'roles' => ['test'],
            'granted_permissions' => ['Countries.list'],
            'denied_permissions' => ['Countries.view'],
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }

    // ─── Helper-level cases ─────────────────────────────────────────────────

    public function test_scope_includes_assigned_and_descendant_locations_and_excludes_foreign_ones(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $devLocation = $this->devLocationId();
        $descendant = LocationsModel::factory()->create(['parent_id' => $devLocation]);
        $foreign = LocationsModel::factory()->root()->create();

        $atDev = $this->userLocationAt($devLocation);
        $atDescendant = $this->userLocationAt($descendant->id);
        $atForeign = $this->userLocationAt($foreign->id);

        $uuids = app(LocationContextService::class)->applyRecordScope(UserLocationsModel::query())->pluck('uuid')->toArray();

        $this->assertContains($atDev->uuid, $uuids);
        $this->assertContains($atDescendant->uuid, $uuids);
        $this->assertNotContains($atForeign->uuid, $uuids);
    }

    public function test_no_authenticated_user_means_no_scoping(): void
    {
        $foreign = $this->userLocationAt($this->foreignLocationId());

        $uuids = app(LocationContextService::class)->applyRecordScope(UserLocationsModel::query())->pluck('uuid')->toArray();

        $this->assertContains($foreign->uuid, $uuids);
    }

    public function test_a_non_location_bearing_model_is_unaffected(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $notification = NotificationsModel::create([
            'recipient_user_id' => 1,
            'recipient_email' => 'test'.uniqid().'@example.com',
            'notification_action_id' => null,
            'template_code' => 'Test TemplateCode '.uniqid(),
            'channel' => 'Test Ch'.uniqid(),
            'location_id' => 999999,
            'subject' => 'Test Subject '.uniqid(),
            'body_html' => 'Test BodyHtml '.uniqid(),
            'body_text' => 'Test BodyText '.uniqid(),
            'attachments_json' => 'Test AttachmentsJson '.uniqid(),
            'data' => ['test'],
            'status_id' => null,
            'dispatch_status' => 'Test Di'.uniqid(),
            'error_message' => 'Test ErrorMessage '.uniqid(),
            'queued_at' => now()->format('Y-m-d H:i:s'),
            'sent_at' => now()->format('Y-m-d H:i:s'),
            'read_at' => now()->format('Y-m-d H:i:s'),
            'failed_at' => now()->format('Y-m-d H:i:s'),
            'bounced_at' => now()->format('Y-m-d H:i:s'),
            'attempt_count' => 1,
            'created_by_id' => UsersModel::DEVELOPER,
        ])->fresh();

        $uuids = app(LocationContextService::class)->applyRecordScope(NotificationsModel::query())->pluck('uuid')->toArray();

        $this->assertContains($notification->uuid, $uuids);
    }

    public function test_null_location_rule_follows_the_sibling_list_services_flag(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $subscription = NotificationSubscriptionsModel::create([
            'notification_action_id' => NotificationActionsModel::factory()->create(['is_subscribable' => true])->id,
            'subscriber_type' => 'user',
            'subscriber_id' => UsersModel::DEVELOPER,
            'location_id' => null,
            'channels' => ['test'],
            'is_active' => true,
            'created_by_id' => UsersModel::DEVELOPER,
        ])->fresh();

        $withNullAllowed = app(LocationContextService::class)->applyRecordScope(NotificationSubscriptionsModel::query())->pluck('uuid')->toArray();
        $this->assertContains($subscription->uuid, $withNullAllowed);

        $withNullExcluded = app(LocationContextService::class)->applyRecordScope(NotificationSubscriptionsModel::query(), null, false)->pluck('uuid')->toArray();
        $this->assertNotContains($subscription->uuid, $withNullExcluded);
    }

    public function test_a_user_with_no_location_assignments_sees_nothing(): void
    {
        $user = UsersModel::factory()->create();
        $devRow = $this->userLocationAt($this->devLocationId());

        $uuids = app(LocationContextService::class)->applyRecordScope(UserLocationsModel::query(), $user)->pluck('uuid')->toArray();

        $this->assertNotContains($devRow->uuid, $uuids);
    }

    public function test_assert_and_can_access_record_helpers(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $foreignRow = $this->userLocationAt($this->foreignLocationId());
        $devRow = $this->userLocationAt($this->devLocationId());

        $this->assertFalse(app(LocationContextService::class)->canAccessRecord($foreignRow));

        try {
            app(LocationContextService::class)->assertCanAccessRecord($foreignRow);
            $this->fail('Expected an HttpException for an out-of-scope record.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }

        app(LocationContextService::class)->assertCanAccessRecord($devRow);
        $this->assertTrue(true, 'assertCanAccessRecord() did not throw for an in-scope record.');
    }

    // ─── HTTP-level cases ───────────────────────────────────────────────────

    public function test_every_single_record_endpoint_404s_for_a_foreign_location_row(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $foreign = $this->userLocationAt($this->foreignLocationId());

        $this->getJson("/api/user-locations/{$foreign->uuid}/view")->assertStatus(404);

        $editPayload = [
            'user_id' => $foreign->user_id,
            'location_id' => $foreign->location_id,
            'role_id' => $foreign->role_id,
            'is_primary' => true,
            'roles' => [],
            'granted_permissions' => [],
            'denied_permissions' => [],
        ];
        // Plan 039: edit/delete on a location-bearing model now 422 for a
        // scoped-out uuid (not 404) -- the uuid's own `exists:` rule already
        // confirmed the row exists somewhere, so "not found" here can only
        // mean "exists, scoped out", and 422 matches "doesn't exist" instead
        // of leaking that distinction. view/delete-check/activity are
        // untouched by that fix (no `exists:` rule to make the leak
        // possible) and stay 404.
        $this->putJson("/api/user-locations/{$foreign->uuid}/edit", $editPayload)->assertStatus(422);

        $this->getJson("/api/user-locations/{$foreign->uuid}/delete/check")->assertStatus(404);
        $this->getJson("/api/user-locations/{$foreign->uuid}/activity")->assertStatus(404);

        $this->deleteJson("/api/user-locations/{$foreign->uuid}/delete")->assertStatus(422);
        $this->assertNotSoftDeleted('user_locations', ['uuid' => $foreign->uuid]);
    }

    public function test_a_dev_location_row_is_reachable(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $dev = $this->userLocationAt($this->devLocationId());

        $this->getJson("/api/user-locations/{$dev->uuid}/view")->assertStatus(200);
    }

    public function test_notification_subscriptions_foreign_404s_and_null_location_is_reachable(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $action = NotificationActionsModel::factory()->create(['is_subscribable' => true]);

        $foreign = NotificationSubscriptionsModel::create([
            'notification_action_id' => $action->id,
            'subscriber_type' => 'user',
            'subscriber_id' => UsersModel::DEVELOPER,
            'location_id' => $this->foreignLocationId(),
            'channels' => ['test'],
            'is_active' => true,
            'created_by_id' => UsersModel::DEVELOPER,
        ])->fresh();
        $this->getJson("/api/notification-subscriptions/{$foreign->uuid}/view")->assertStatus(404);

        $nullLocation = NotificationSubscriptionsModel::create([
            'notification_action_id' => NotificationActionsModel::factory()->create(['is_subscribable' => true])->id,
            'subscriber_type' => 'user',
            'subscriber_id' => UsersModel::DEVELOPER,
            'location_id' => null,
            'channels' => ['test'],
            'is_active' => true,
            'created_by_id' => UsersModel::DEVELOPER,
        ])->fresh();
        $this->getJson("/api/notification-subscriptions/{$nullLocation->uuid}/view")->assertStatus(200);
    }

    public function test_a_non_bearing_notification_with_a_foreign_location_id_is_unaffected(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $notification = NotificationsModel::create([
            'recipient_user_id' => 1,
            'recipient_email' => 'test'.uniqid().'@example.com',
            'notification_action_id' => null,
            'template_code' => 'Test TemplateCode '.uniqid(),
            'channel' => 'Test Ch'.uniqid(),
            'location_id' => 999999,
            'subject' => 'Test Subject '.uniqid(),
            'body_html' => 'Test BodyHtml '.uniqid(),
            'body_text' => 'Test BodyText '.uniqid(),
            'attachments_json' => 'Test AttachmentsJson '.uniqid(),
            'data' => ['test'],
            'status_id' => null,
            'dispatch_status' => 'Test Di'.uniqid(),
            'error_message' => 'Test ErrorMessage '.uniqid(),
            'queued_at' => now()->format('Y-m-d H:i:s'),
            'sent_at' => now()->format('Y-m-d H:i:s'),
            'read_at' => now()->format('Y-m-d H:i:s'),
            'failed_at' => now()->format('Y-m-d H:i:s'),
            'bounced_at' => now()->format('Y-m-d H:i:s'),
            'attempt_count' => 1,
            'created_by_id' => UsersModel::DEVELOPER,
        ])->fresh();

        $this->getJson("/api/notifications/{$notification->uuid}/view")->assertStatus(200);
    }

    public function test_manage_permissions_404s_for_foreign_and_succeeds_for_dev_location(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $foreign = $this->userLocationAt($this->foreignLocationId());
        $dev = $this->userLocationAt($this->devLocationId());

        $payload = ['granted_permissions' => [], 'denied_permissions' => []];

        $this->postJson("/api/user-locations/{$foreign->uuid}/manage-permissions", $payload)->assertStatus(404);
        $this->postJson("/api/user-locations/{$dev->uuid}/manage-permissions", $payload)->assertStatus(200);
    }

    public function test_bulk_ids_mode_intersects_with_the_record_scope(): void
    {
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));

        $foreign = $this->userLocationAt($this->foreignLocationId());
        $dev = $this->userLocationAt($this->devLocationId());

        $foreignResult = app(RecordScopeProbeListService::class)->processBulkAction(
            ['action' => 'probe', 'mode' => 'ids', 'ids' => [$foreign->uuid]],
            UserLocationsModel::query(),
        );
        $this->assertSame(422, $foreignResult['code']);
        $this->assertSame('None of the provided ids are within this scope.', $foreignResult['message']);

        $devResult = app(RecordScopeProbeListService::class)->processBulkAction(
            ['action' => 'probe', 'mode' => 'ids', 'ids' => [$dev->uuid]],
            UserLocationsModel::query(),
        );
        $this->assertStringStartsWith('No service class found', $devResult['message']);
    }
}

class RecordScopeProbeListService
{
    use ListServiceTrait;

    protected static array $bulkActions = ['probe'];
}
