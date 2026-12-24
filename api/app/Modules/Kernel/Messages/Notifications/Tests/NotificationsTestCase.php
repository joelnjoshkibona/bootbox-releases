<?php

namespace App\Modules\Kernel\Messages\Notifications\Tests;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Messages\Notifications\NotificationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * Shared base for every generated Notifications test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture
 * builder below, so it is NOT protected from --force the way the split
 * *ServiceTest classes that extend it are.
 */
abstract class NotificationsTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createNotificationFixture(array $overrides = []): NotificationsModel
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
            'queued_at' => now()->format('Y-m-d H:i:s'),
            'sent_at' => now()->format('Y-m-d H:i:s'),
            'read_at' => now()->format('Y-m-d H:i:s'),
            'failed_at' => now()->format('Y-m-d H:i:s'),
            'bounced_at' => now()->format('Y-m-d H:i:s'),
            'attempt_count' => 1,
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }

    /**
     * Build a user with a single-purpose role granting exactly the given
     * permission names (by name, resolved against the seeded permissions
     * table) at location 1, and switch the authenticated user to it.
     * Used to exercise the ownership-vs-deleteAny path, which the
     * DEVELOPER test user can't (it holds every permission).
     */
    protected function actingAsUserWithPermissions(array $permissionNames): UsersModel
    {
        $permissionIds = PermissionsModel::query()
            ->whereIn('name', $permissionNames)
            ->pluck('name')
            ->toArray();

        $this->assertCount(
            count($permissionNames),
            $permissionIds,
            'Expected all requested permission names to exist in the seeded permissions table.'
        );

        $role = RolesModel::factory()->create(['permissions' => $permissionIds]);

        $user = UsersModel::factory()->create();

        UserLocationsModel::create([
            'user_id' => $user->id,
            'location_id' => 1,
            'is_primary' => true,
            'role_id' => $role->id,
            'roles' => [],
            'created_by_id' => (int) UsersModel::DEVELOPER,
        ]);

        Sanctum::actingAs($user->fresh());

        return $user;
    }
}
