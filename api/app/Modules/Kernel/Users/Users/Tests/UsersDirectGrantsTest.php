<?php

namespace App\Modules\Kernel\Users\Users\Tests;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** POST/DELETE /users/{uuid}/direct-grants (Users.managePermissions). */
class UsersDirectGrantsTest extends TestCase
{
    use WorksInOrganizations;

    private $org;

    private $viewer;

    private array $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = $this->makeOrganization('Kilima Retail');
        $this->viewer = $this->makeMember($this->org, 'viewer');
        $this->owner = $this->asMember($this->makeMember($this->org, 'owner'), $this->org);
    }

    private function primaryRow(): UserLocationsModel
    {
        return UserLocationsModel::withoutGlobalScopes()->where('user_id', $this->viewer->id)->where('is_primary', true)->firstOrFail();
    }

    public function test_a_grant_lands_on_the_primary_row_and_takes_effect_with_its_reason_in_the_audit_log(): void
    {
        $this->assertNotContains('Media.list', EffectivePermissionService::instance()->orgWide($this->viewer, $this->org->id));

        $this->withHeaders($this->owner)->postJson("/api/users/{$this->viewer->uuid}/direct-grants", ['permission' => 'Media.list', 'reason' => 'Covering for Neema until 31 Oct'])
            ->assertOk()->assertJsonPath('data.granted_permissions', ['Media.list']);

        $this->assertSame(['Media.list'], $this->primaryRow()->granted_permissions);
        $this->assertContains('Media.list', EffectivePermissionService::instance()->orgWide($this->viewer, $this->org->id));
        $entry = ActivityLogsModel::query()->where('module', 'UserLocationsModel')->where('message', 'like', '%Covering for Neema%')->first();
        $this->assertNotNull($entry);
        $this->assertSame($this->org->id, $entry->organization_id);
    }

    public function test_granting_twice_keeps_one_entry_and_revoking_removes_it(): void
    {
        $url = "/api/users/{$this->viewer->uuid}/direct-grants";
        $this->withHeaders($this->owner)->postJson($url, ['permission' => 'Media.list'])->assertOk();
        $this->withHeaders($this->owner)->postJson($url, ['permission' => 'Media.list'])->assertOk()->assertJsonPath('data.granted_permissions', ['Media.list']);

        $this->withHeaders($this->owner)->deleteJson($url.'/Media.list')->assertOk()->assertJsonPath('data.granted_permissions', []);
        $this->assertSame([], $this->primaryRow()->granted_permissions);
        $this->assertNotContains('Media.list', EffectivePermissionService::instance()->orgWide($this->viewer, $this->org->id));
    }

    public function test_validation(): void
    {
        $url = "/api/users/{$this->viewer->uuid}/direct-grants";
        $this->withHeaders($this->owner)->postJson($url, [])->assertStatus(422)->assertJsonValidationErrors('permission');
        $this->withHeaders($this->owner)->postJson($url, ['permission' => 'Nope.nothing'])->assertStatus(422)->assertJsonValidationErrors('permission');
        $this->withHeaders($this->owner)->postJson($url, ['permission' => 'Menus.list'])->assertStatus(422)->assertJsonValidationErrors('permission'); // platform only
    }

    public function test_without_users_manage_permissions_it_is_403(): void
    {
        $editor = $this->asMember($this->makeMember($this->org, 'editor'), $this->org);

        $this->withHeaders($editor)->postJson("/api/users/{$this->viewer->uuid}/direct-grants", ['permission' => 'Media.list'])->assertForbidden();
    }

    public function test_a_user_of_another_organization_is_not_found(): void
    {
        $other = $this->makeOrganization('Pwani Agro Dealers');
        $stranger = $this->makeMember($other, 'viewer');

        $this->withHeaders($this->owner)->postJson("/api/users/{$stranger->uuid}/direct-grants", ['permission' => 'Media.list'])->assertNotFound();
        $this->assertSame([], (array) UserLocationsModel::withoutGlobalScopes()->where('user_id', $stranger->id)->firstOrFail()->granted_permissions);
    }

    public function test_nobody_can_give_a_permission_they_do_not_hold(): void
    {
        $role = $this->makeCustomRole($this->org, 'Grant keeper', ['Users.managePermissions']);
        $keeper = $this->asMember($this->makeMember($this->org, 'viewer', [$role]), $this->org);

        $this->withHeaders($keeper)->postJson("/api/users/{$this->viewer->uuid}/direct-grants", ['permission' => 'Roles.delete'])->assertStatus(422);
    }
}
