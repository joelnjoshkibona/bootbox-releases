<?php

namespace App\Modules\Kernel\Content\Menus\Tests;

use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Modules\Kernel\Content\Menus\Seeders\MenusSeeder;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Modules\ModuleRegistry;
use Tests\TestCase;

/**
 * A module may declare a sidebar section of its own ("menu_sections" in module.json), which menu entries then name as
 * their "section": a product groups its modules under one dropdown or panel without touching MenusSeederData.json.
 */
class MenusModuleSectionsTest extends TestCase
{
    private const PLATFORM = [['key' => 'system', 'title' => 'System', 'icon' => 'Server', 'display_mode' => 'panel', 'position' => 14]];

    private function module(string $key, array $manifest): array
    {
        return ['key' => $key, 'tier' => 'Custom', 'enabled' => true, 'manifest' => ['key' => $key] + $manifest];
    }

    public function test_a_module_section_follows_the_platform_sections(): void
    {
        $sections = MenusSeeder::sections(self::PLATFORM, [
            'Tasks' => $this->module('Tasks', ['menu_sections' => [['key' => 'work', 'title' => 'Work', 'icon' => 'Briefcase', 'display_mode' => 'dropdown', 'position' => 3]]]),
            'Plain' => $this->module('Plain', []),
        ]);

        $this->assertSame(['system', 'work'], array_column($sections, 'key'));
        $this->assertSame('Tasks', $sections[1]['module']);
    }

    public function test_a_section_key_used_twice_fails_loudly(): void
    {
        $this->expectExceptionMessage('Menu section system is declared twice (Tasks)');
        MenusSeeder::sections(self::PLATFORM, ['Tasks' => $this->module('Tasks', ['menu_sections' => [['key' => 'system', 'title' => 'Mine', 'display_mode' => 'dropdown']]])]);
    }

    public function test_a_section_needs_a_known_display_mode(): void
    {
        $this->expectExceptionMessage('unknown display_mode');
        MenusSeeder::sections(self::PLATFORM, ['Tasks' => $this->module('Tasks', ['menu_sections' => [['key' => 'work', 'title' => 'Work', 'display_mode' => 'drawer']]])]);
    }

    public function test_the_seed_writes_every_declared_section_as_a_group_row(): void
    {
        $data = json_decode((string) file_get_contents(app_path('Modules/Kernel/Content/Menus/Seeders/MenusSeederData.json')), true);
        foreach (MenusSeeder::sections($data['sections'], ModuleRegistry::all()) as $section) {
            $row = MenusModel::query()->where('module_route', 'section:'.$section['key'])->first();
            $this->assertNotNull($row, "section {$section['key']} is seeded");
            $this->assertNull($row->url);
            $this->assertSame($section['display_mode'], $row->display_mode);
        }
    }

    public function test_modules_may_share_a_section_they_each_declare_the_first_one_wins(): void
    {
        // each generated module of a sidebar section declares it
        $work = ['key' => 'planning', 'title' => 'Planning', 'icon' => 'ClipboardList', 'display_mode' => 'dropdown'];
        $sections = MenusSeeder::sections(self::PLATFORM, [
            'Tasks' => $this->module('Tasks', ['menu_sections' => [$work]]),
            'TaskNotes' => $this->module('TaskNotes', ['menu_sections' => [['title' => 'Other'] + $work]]),
        ]);
        $this->assertSame(['system', 'planning'], array_column($sections, 'key'));
        $this->assertSame(['Planning', 'Tasks'], [$sections[1]['title'], $sections[1]['module']]);
    }

    public function test_a_reseed_brings_an_unedited_row_up_to_its_manifest_and_leaves_an_edited_one(): void
    {
        $row = MenusModel::query()->where('module_route', 'like', 'module:%')->where('updated_by_id', UsersModel::SYSTEM)->firstOrFail();
        [$icon, $position] = [$row->icon, (int) $row->position];
        MenusModel::withoutEvents(fn () => $row->forceFill(['icon' => 'Circle', 'position' => 99])->save()); // still the system's: as an older spec left it
        (new MenusSeeder)->run();
        $row->refresh();
        $this->assertSame([$icon, $position], [$row->icon, (int) $row->position]);

        MenusModel::withoutEvents(fn () => $row->forceFill(['icon' => 'Star', 'updated_by_id' => UsersModel::query()->where('id', '!=', UsersModel::SYSTEM)->value('id')])->save()); // a user changed it
        (new MenusSeeder)->run();
        $this->assertSame('Star', $row->refresh()->icon);
    }

    public function test_an_entry_that_names_no_section_stands_at_the_top_of_the_menu(): void
    {
        // a name no product uses: a real module of the same key would win and be seeded in its place
        $all = new \ReflectionProperty(ModuleRegistry::class, 'all');
        try {
            $all->setValue(null, ModuleRegistry::all() + ['MenuProbe' => $this->module('MenuProbe', ['menu' => ['title' => 'MenuProbe', 'url' => '/menu-probe']])]);
            (new MenusSeeder)->run();
        } finally {
            ModuleRegistry::flush();
        }
        $this->assertNull(MenusModel::query()->where('module_route', 'module:MenuProbe:/menu-probe')->firstOrFail()->parent_id);
    }
}
