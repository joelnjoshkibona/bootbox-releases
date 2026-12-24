<?php

namespace Tests\Conventions;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Platform\Modules\ModuleRegistry;
use Tests\TestCase;

/**
 * P110: a module says what each main role gets of its permissions by default, from its own module.json
 * ("role_defaults": { "editor": [...], "viewer": [...] }); Core's MainRoles adds them to the role's own set and never
 * names a product module's permissions.
 */
class ModuleRoleDefaultsTest extends TestCase
{
    private const ROLE_KEYS = [RolesModel::EDITOR, RolesModel::VIEWER];

    public function test_module_defaults_are_merged_into_the_main_roles_own_set(): void
    {
        $modules = [
            'Tasks' => ['manifest' => ['key' => 'Tasks', 'role_defaults' => ['editor' => ['Tasks.list', 'Tasks.view', 'Tasks.create'], 'viewer' => ['Tasks.list']]]],
            'Projects' => ['manifest' => ['key' => 'Projects', 'role_defaults' => ['editor' => ['Projects.list', 'Tasks.list']]]],
            'Plain' => ['manifest' => ['key' => 'Plain']],
        ];

        $this->assertSame(['Tasks.list', 'Tasks.view', 'Tasks.create', 'Projects.list'], MainRoles::moduleDefaults('editor', $modules));
        $this->assertSame(['Tasks.list'], MainRoles::moduleDefaults('viewer', $modules));
        $this->assertSame([], MainRoles::moduleDefaults('admin', $modules));
    }

    public function test_owner_and_admin_keep_everything_and_the_others_keep_their_own_set(): void
    {
        $this->assertSame('*', MainRoles::defaultPermissions(RolesModel::OWNER));
        $this->assertSame('*', MainRoles::defaultPermissions(RolesModel::ADMIN));
        foreach (self::ROLE_KEYS as $key) {
            $own = MainRoles::roles()[$key][2];
            $this->assertSame([], array_values(array_diff($own, (array) MainRoles::defaultPermissions($key))), "{$key} keeps its own defaults");
        }
    }

    public function test_every_declared_default_is_one_of_the_modules_own_permissions_for_editor_or_viewer(): void
    {
        $this->assertNotEmpty(ModuleRegistry::all(), 'the loader finds the modules');
        foreach (ModuleRegistry::all() as $key => $module) {
            $declared = $module['manifest']['role_defaults'] ?? null;
            if ($declared === null) {
                continue;
            }
            $this->assertIsArray($declared, "{$key}: role_defaults is an object of role keys");
            foreach ($declared as $role => $names) {
                $this->assertContains($role, array_merge(self::ROLE_KEYS, MainRoles::productKeys()), "{$key}: only editor, viewer and the product's main roles take defaults (owner and admin hold everything)");
                foreach ((array) $names as $name) {
                    $this->assertStringStartsWith($key.'.', (string) $name, "{$key}: a module gives away only its own permissions ({$name})");
                }
            }
        }
    }
}
