<?php

namespace App\Modules\Kernel\Messages\NotificationMappings\Tests;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * Shared base for every generated NotificationMappings test class.
 *
 * Regenerated freely — it tracks the module's own schema via the fixture
 * builder below, so it is NOT protected from --force the way the split
 * *ServiceTest classes that extend it are.
 */
abstract class NotificationMappingsTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createNotificationMappingFixture(array $overrides = []): NotificationMappingsModel
    {
        static $uniqueSequence = 0;
        $uniqueSequence++;

        return NotificationMappingsModel::create(array_merge([
            'notification_action_id' => NotificationActionsModel::factory()->create()->id,
            'mailable_class' => 'Test MailableClass '.uniqid(),
            'channel' => 'Test Channel '.uniqid(),
            'is_active' => true,
            'channel' => 'U'.$uniqueSequence,
            'created_by_id' => UsersModel::DEVELOPER,
        ], $overrides))->fresh();
    }
}
