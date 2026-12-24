<?php

namespace App\Modules\Kernel\Messages\NotificationActions\Tests;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * Shared base for every generated NotificationActions test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture
 * builder below, so it is NOT protected from --force the way the split
 * *ServiceTest classes that extend it are.
 */
abstract class NotificationActionsTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createNotificationActionFixture(array $overrides = []): NotificationActionsModel
    {
        return NotificationActionsModel::create(array_merge([
            'action_key' => 'Test ActionKey '.uniqid(),
            'label' => 'Test Label '.uniqid(),
            'module' => 'Test Module '.uniqid(),
            'description' => 'Test Description '.uniqid(),
            'is_active' => true,
            'is_subscribable' => true,
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }
}
