<?php

namespace App\Modules\Core\Messages\Announcements\Tests;

use App\Modules\Core\Messages\Announcements\AnnouncementsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ActsWithoutPermission;
use Tests\TestCase;

/**
 * Shared base for every Announcements test class.
 *
 * createAnnouncementFixture() delegates to AnnouncementsFactory rather than
 * building a raw ::create([...]) payload, because Announcements' columns
 * are not freely assignable generic scalars the way most modules' are:
 * `status` is a closed enum (AnnouncementsModel::STATUSES) that drives the
 * isDraft()/isScheduled()/isSent() guards exercised throughout this
 * module's Services, and `recipients`/`channels` are structured
 * ({type,id} pairs / channel-name lists), not arbitrary arrays. The
 * factory already encodes the valid shape (see AnnouncementsFactory) and its
 * sent()/scheduled() states, so every test that needs a non-draft fixture
 * should call those states explicitly rather than passing raw overrides
 * for `status`.
 */
abstract class AnnouncementsTestCase extends TestCase
{
    use ActsWithoutPermission;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    protected function createAnnouncementFixture(array $overrides = []): AnnouncementsModel
    {
        return AnnouncementsModel::factory()->create($overrides)->fresh();
    }
}
