<?php

namespace App\Modules\Kernel\Access\Permissions\Tests;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Platform\Modules\ModuleRegistry;
use ReflectionProperty;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** a module that says "platform_only": true in its module.json is a platform tool, like Logs. */
class ModulePlatformOnlyTest extends TestCase
{
    use WorksInOrganizations;

    protected function tearDown(): void
    {
        ModuleRegistry::flush();
        parent::tearDown();
    }

    /** Media stands in for a product module that declares itself platform-only. */
    private function declareMediaPlatformOnly(): void
    {
        $all = ModuleRegistry::all();
        $all['Media']['manifest']['platform_only'] = true;
        (new ReflectionProperty(ModuleRegistry::class, 'all'))->setValue(null, $all);
        app(EffectivePermissionService::class)->bump();
    }

    public function test_the_core_tools_stay_platform_only_and_a_plain_module_does_not_join_them(): void
    {
        // A product's own platform tools may join; the core four are always there.
        $this->assertSame([], array_diff(MainRoles::PLATFORM_ONLY_MODULES, MainRoles::platformOnlyModules()));
        $this->assertFalse(MainRoles::isPlatformOnly('Media.list'));
    }

    public function test_a_declared_module_is_held_by_no_organization_role_even_from_a_seeded_row(): void
    {
        $org = $this->makeOrganization('Mlimani');
        $headers = $this->asUserIn($this->makeUserIn($org, 'owner'), $org);
        $this->getJson('/api/media/list', $headers)->assertOk();

        $this->declareMediaPlatformOnly();

        $this->assertContains('Media', MainRoles::platformOnlyModules());
        $this->assertTrue(MainRoles::isPlatformOnly('Media.list'));
        $this->assertNotContains('Media.list', MainRoles::permissionNames('*'));
        $this->getJson('/api/media/list', $headers)->assertForbidden();
        $this->postJson('/api/roles/create', ['name' => 'Files', 'permissions' => ['Notifications.list', 'Media.list']], $headers)
            ->assertStatus(422)->assertJsonValidationErrors('permissions.1');
    }
}
