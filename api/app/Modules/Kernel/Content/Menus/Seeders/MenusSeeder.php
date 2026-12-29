<?php

namespace App\Modules\Kernel\Content\Menus\Seeders;

use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

/**
 * The sidebar of a fresh install. MenusSeederData.json holds the platform's sections (Users and access,
 * Locations, Approvals, System, Configuration); a module may add a section of its own in its module.json
 * ("menu_sections": [{ key, title, icon, display_mode, position }]), which its own and other modules' "menu" entries then
 * name as their "section" (a product's group of modules). Every link comes from its module's module.json ("menu"). Rows are found by
 * module_route ("section:{key}", "module:{Key}:{url}"), never by id: a database that exists gets the new rows, and a
 * row an admin moved, renamed or switched off in Menu Management is left as it is.
 */
class MenusSeeder extends Seeder
{
    public function run(): void
    {
        $data = json_decode(File::get(__DIR__.'/MenusSeederData.json'), true);

        Helpers::saveModuleCRUDPermissions('Menus');
        foreach ($data['permissions'] ?? [] as $record) {
            Helpers::savePermission($record);
        }

        MenusModel::withoutEvents(function () use ($data) {
            $sections = [];
            foreach (self::sections($data['sections'], ModuleRegistry::all()) as $section) {
                $sections[$section['key']] = $this->ensure('section:'.$section['key'], [
                    'parent_id' => null, 'title' => $section['title'], 'url' => null, 'icon' => $section['icon'] ?? null,
                    'display_mode' => $section['display_mode'], 'animation' => $section['animation'] ?? 'default',
                    'permission' => null, 'position' => $section['position'],
                ])->id;
            }

            foreach (ModuleRegistry::all() as $key => $module) {
                $declared = [];
                foreach (self::entries($module) as $entry) {
                    $declared[] = "module:{$key}:{$entry['url']}";
                    $this->ensure("module:{$key}:{$entry['url']}", [
                        'parent_id' => ! empty($entry['section']) ? ($sections[$entry['section']] ?? throw new \RuntimeException("{$key}'s menu names an unknown section {$entry['section']}")) : null,
                        'title' => $entry['title'], 'url' => $entry['url'], 'icon' => $entry['icon'] ?? null,
                        'group_label' => $entry['group_label'] ?? null, 'display_mode' => null, 'animation' => 'default',
                        'permission' => array_key_exists('permission', $entry) ? $entry['permission'] : "{$key}.list", 'position' => $entry['position'] ?? 0,
                    ]);
                }
                // a row this module no longer declares (it became a tab only) goes, while nobody has edited it
                MenusModel::query()->where('module_route', 'like', "module:{$key}:%")->whereNotIn('module_route', $declared)
                    ->where('updated_by_id', UsersModel::SYSTEM)->delete();
            }
        });
    }

    /**
     * The platform's sections followed by the ones modules declare ("menu_sections"); a key used twice fails loudly.
     *
     * @param  list<array>  $platform  MenusSeederData.json's sections
     * @param  array<string, array>  $modules  ModuleRegistry entries
     * @return list<array>
     */
    public static function sections(array $platform, array $modules): array
    {
        $out = [];
        foreach ($platform as $section) {
            $out[$section['key']] = $section;
        }
        foreach ($modules as $key => $module) {
            foreach ($module['manifest']['menu_sections'] ?? [] as $section) {
                foreach (['key', 'title', 'display_mode'] as $field) {
                    if (empty($section[$field])) {
                        throw new \RuntimeException("{$key}'s menu section needs a {$field}");
                    }
                }
                if (! in_array($section['display_mode'], ['dropdown', 'panel', 'section'], true)) {
                    throw new \RuntimeException("{$key}'s menu section {$section['key']} has an unknown display_mode {$section['display_mode']}");
                }
                if (isset($out[$section['key']])) {
                    // several generated modules may each declare the section they share; the first one wins
                    if (isset($out[$section['key']]['module'])) {
                        continue;
                    }
                    throw new \RuntimeException("Menu section {$section['key']} is declared twice ({$key})");
                }
                $out[$section['key']] = $section + ['icon' => null, 'position' => 0, 'module' => $key];
            }
        }

        return array_values($out);
    }

    /** @return list<array> a module's menu entries ("menu" may be one entry or a list) */
    public static function entries(array $module): array
    {
        $menu = $module['manifest']['menu'] ?? [];

        return isset($menu['title']) ? [$menu] : $menu;
    }

    /**
     * The row for a menu entry, made once. While nobody has edited it (it is still the system's), a reseed brings it
     * up to the module's manifest, so a regenerated module's icon, section and place follow its spec; once a user has
     * changed it in Menu Management, it is theirs and left alone.
     */
    private function ensure(string $moduleRoute, array $attributes): MenusModel
    {
        $row = MenusModel::query()->where('module_route', $moduleRoute)->first();
        if ($row) {
            if ((string) $row->updated_by_id === (string) UsersModel::SYSTEM) {
                $row->forceFill($attributes)->save();
            }

            return $row;
        }

        return MenusModel::query()->create($attributes + [
            'module_route' => $moduleRoute, 'is_active' => true,
            'created_by_id' => UsersModel::SYSTEM, 'updated_by_id' => UsersModel::SYSTEM,
        ]);
    }
}
