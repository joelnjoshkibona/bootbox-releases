<?php

namespace App\Modules\Kernel\Messages\NotificationActions\Tests;

use App\Modules\Kernel\Messages\NotificationActions\NotificationActionsModel;
use App\Modules\Kernel\Messages\NotificationMappings\NotificationMappingsModel;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * The notification actions and their message mappings are one list for the whole platform, not an organization's:
 * switching sign-in codes off there would stop every organization's users from signing in with a code. Only the
 * platform's developer may change them; an organization's Owner and Admin cannot.
 */
class NotificationCatalogIsPlatformToolTest extends TestCase
{
    use WorksInOrganizations;

    public function test_an_organization_owner_cannot_switch_off_a_platform_notification(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $otp = NotificationActionsModel::where('action_key', 'auth.otp_sent')->firstOrFail();
        $mapping = NotificationMappingsModel::where('notification_action_id', $otp->id)->firstOrFail();

        foreach (['owner', 'admin'] as $role) {
            $this->app['auth']->forgetGuards();
            $headers = $this->asMember($this->makeMember($org, $role), $org);
            $this->withHeaders($headers)->putJson("/api/notification-actions/{$otp->uuid}/edit", ['is_active' => false])->assertForbidden();
            $this->withHeaders($headers)->putJson("/api/notification-mappings/{$mapping->uuid}/edit", ['is_active' => false])->assertForbidden();
        }

        $this->assertTrue((bool) $otp->fresh()->is_active);
        $this->assertTrue((bool) $mapping->fresh()->is_active);
    }
}
