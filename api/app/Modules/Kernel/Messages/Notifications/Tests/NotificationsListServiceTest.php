<?php

namespace App\Modules\Kernel\Messages\Notifications\Tests;

use App\Modules\Kernel\Users\Users\UsersModel;

class NotificationsListServiceTest extends NotificationsTestCase
{
    public function test_can_list_notifications(): void
    {
        $f1 = $this->createNotificationFixture();
        $f2 = $this->createNotificationFixture();
        $f3 = $this->createNotificationFixture();

        $response = $this->getJson('/api/notifications/list');

        $response->assertStatus(200)->assertJson(['status' => true]);
        $uuids = collect($response->json('data.data'))->pluck('uuid');
        foreach ([$f1, $f2, $f3] as $made) { // every record made is listed
            $this->assertContains($made->uuid, $uuids);
        }
    }

    public function test_null_location_notification_is_visible_in_list(): void
    {
        // Regression coverage: notification recipients aren't inherently
        // location-scoped, and location_id is frequently null (system-wide
        // events) or set to a location outside the caller's accessible
        // tree. NotificationsListService overrides the framework-wide
        // location filter (which uses whereIn(location_id, ...) — never
        // matching NULL) as a no-op specifically for this endpoint, so
        // these rows must never be silently hidden the way they would be
        // under the default consolidated location filter.
        $nullLocation = $this->createNotificationFixture(['location_id' => null]);
        $foreignLocation = $this->createNotificationFixture(['location_id' => 999999]);

        $response = $this->getJson('/api/notifications/list');

        $response->assertStatus(200);

        $uuids = collect($response->json('data.data'))->pluck('uuid');
        $this->assertTrue($uuids->contains($nullLocation->uuid));
        $this->assertTrue($uuids->contains($foreignLocation->uuid));
    }

    public function test_my_flag_scopes_list_to_authenticated_users_own_notifications(): void
    {
        $developerId = (int) UsersModel::DEVELOPER;
        $mine = $this->createNotificationFixture(['recipient_user_id' => $developerId]);
        $someoneElses = $this->createNotificationFixture(['recipient_user_id' => $developerId + 1]);

        $response = $this->getJson('/api/notifications/list?my=1');

        $response->assertStatus(200);

        $uuids = collect($response->json('data.data'))->pluck('uuid');
        $this->assertTrue($uuids->contains($mine->uuid));
        $this->assertFalse($uuids->contains($someoneElses->uuid));
    }

    public function test_cannot_list_notifications_without_permission(): void
    {
        $this->actingAsUserWithoutPermission();

        $response = $this->getJson('/api/notifications/list');

        $response->assertStatus(403);
    }
}
