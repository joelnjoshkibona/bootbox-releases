<?php

namespace App\Modules\Core\Work\Dashboard\Tests;

use App\Modules\Kernel\Access\Roles\Services\RolesInsights;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * Home's tiles count what the pages they stand for count (2026-11-25 review: Home said 5 users, 5 roles and 184
 * permissions where Users and Roles said 3, 4 and 160): an organization's users only, never the platform's developer
 * role or its platform-only permissions.
 */
class DashboardCountsTest extends TestCase
{
    use WorksInOrganizations;

    public function test_users_roles_and_permissions_match_the_users_and_roles_pages(): void
    {
        $org = $this->makeOrganization('Counted Shop');
        $owner = $this->makeUserIn($org, 'owner');
        $this->makeUserIn($org, 'viewer');
        $this->makeUserIn($this->makeOrganization('Another Shop'), 'owner'); // another organization's user: not counted

        $as = $this->asUserIn($owner, $org);
        $stats = $this->getJson('/api/dashboard/stats', $as)->assertOk()->json('data');
        $users = $this->getJson('/api/users/list', $as)->assertOk()->json('data.meta.total');

        $this->assertSame($users, $stats['users']['total']);
        $this->assertSame(RolesInsights::visible()->count(), $stats['access']['total_roles']);
        $this->assertSame(RolesInsights::make()->permissionsTotal(), $stats['access']['total_permissions']);
    }
}
