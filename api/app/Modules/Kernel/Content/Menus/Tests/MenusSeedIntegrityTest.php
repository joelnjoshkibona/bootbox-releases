<?php

namespace App\Modules\Kernel\Content\Menus\Tests;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Modules\Kernel\Content\Menus\Seeders\MenusSeeder;
use App\Platform\Modules\ModuleRegistry;
use Tests\TestCase;

/**
 * The seeded sidebar of every fresh install: the sections of MenusSeederData.json and each module's own
 * "menu" entries, as the kit prototype's MENU (parts_shell.js) draws them, and the permissions the API routes behind each page
 * really check. It is hand-maintained, and went wrong quietly before: links with no
 * permission that every user was shown, and links to pages that do not exist. A parent has no
 * permission of its own: it shows when ANY child shows, which GET /menus/mine computes.
 */
class MenusSeedIntegrityTest extends TestCase
{
    /** Visible to every signed-in user. */
    private const ALWAYS_VISIBLE = [''];

    /** The org-relative path the web app routes each leaf to (/{org}/{url}), in sidebar order. */
    private const URLS = [
        '',
        'users', 'roles', 'permissions',
        'locations',
        'approvals', 'delegations',
        'reports',
        'logs', 'activity', 'queue', 'scheduled-tasks',
        'notifications',
        'media',
        'settings', 'menus', 'approval-workflows',
    ];

    /** @return array<int, array> seeded rows keyed by id */
    private function seeded(): array
    {
        // What the seed wrote: the sections from MenusSeederData.json and each module's own menu entries.
        return MenusModel::query()->orderBy('position')->orderBy('id')->get()
            ->mapWithKeys(fn (MenusModel $m) => [$m->id => ['id' => $m->id, 'parent_id' => $m->parent_id, 'title' => $m->title, 'url' => $m->url,
                'permission' => $m->permission, 'display_mode' => $m->display_mode, 'animation' => $m->animation, 'group_label' => $m->group_label,
                'position' => $m->position, 'module_route' => $m->module_route]])->all();
    }

    /** @return string[] */
    private function permissionsOf(array $row): array
    {
        return array_values(array_filter((array) ($row['permission'] ?? [])));
    }

    /** @return array<int, array> the rows that link somewhere */
    private function leaves(): array
    {
        return array_filter($this->seeded(), fn (array $row) => $row['url'] !== null);
    }

    public function test_the_seed_is_a_well_formed_tree(): void
    {
        $rows = $this->seeded();

        foreach ($rows as $id => $row) {
            if ($row['parent_id'] !== null) {
                $this->assertArrayHasKey($row['parent_id'], $rows, "'{$row['title']}' (id {$id}) has a parent id that is not in the seed");
                $this->assertNull($rows[$row['parent_id']]['url'], "'{$row['title']}' hangs under a row that links somewhere; only groups have children");
                $this->assertNull($rows[$row['parent_id']]['parent_id'], "'{$row['title']}' is nested deeper than two levels");
            }
        }

        $titles = [];
        foreach ($rows as $row) {
            $key = ($row['parent_id'] ?? 'root').'/'.$row['title'];
            $this->assertArrayNotHasKey($key, $titles, "two rows called '{$row['title']}' under the same parent");
            $titles[$key] = true;
        }
    }

    public function test_every_permission_a_row_names_exists(): void
    {
        $known = PermissionsModel::query()->pluck('name')->all();
        $this->assertNotEmpty($known, 'the permissions table is empty, so this check would pass over nothing');

        foreach ($this->seeded() as $row) {
            // a switched-off module's rows stay (the menu hides them) and name permissions it no longer seeds
            if ($row['module_route'] && ! ModuleRegistry::isEnabled(explode(':', (string) $row['module_route'])[1] ?? '')) {
                continue;
            }
            foreach ($this->permissionsOf($row) as $permission) {
                $this->assertContains($permission, $known, "'{$row['title']}' is gated by '{$permission}', which no module defines");
            }
        }
    }

    public function test_every_link_has_exactly_one_permission_except_the_dashboard(): void
    {
        foreach ($this->leaves() as $row) {
            if (in_array($row['url'], self::ALWAYS_VISIBLE, true)) {
                $this->assertSame([], $this->permissionsOf($row), 'the Dashboard is open to every member');

                continue;
            }

            $this->assertCount(1, $this->permissionsOf($row), "'{$row['title']}' ({$row['url']}) must hold exactly one permission");
        }
    }

    public function test_a_parent_holds_no_permission_and_a_display_mode(): void
    {
        $rows = $this->seeded();
        $parents = array_filter($rows, fn (array $row) => array_filter($rows, fn (array $child) => $child['parent_id'] === $row['id']) !== []);

        // the platform's five (Users and access, Locations, Approvals, System, Configuration) and any a module declares
        $data = json_decode((string) file_get_contents(app_path('Modules/Kernel/Content/Menus/Seeders/MenusSeederData.json')), true);
        $declared = array_column(MenusSeeder::sections($data['sections'], ModuleRegistry::all()), 'title');
        $this->assertSame([], array_values(array_diff(array_column($parents, 'title'), $declared)), 'every group is a declared section');
        foreach (['Users and access', 'Locations', 'Approvals', 'System', 'Configuration'] as $title) {
            $this->assertContains($title, array_column($parents, 'title'));
        }
        foreach ($parents as $parent) {
            $this->assertSame([], $this->permissionsOf($parent), "'{$parent['title']}' shows when any child does; it holds no permission");
            $this->assertContains($parent['display_mode'], ['dropdown', 'panel', 'section'], "'{$parent['title']}' needs a display mode");
            $this->assertSame('default', $parent['animation']);
        }
    }

    public function test_the_links_are_the_prototypes_in_the_prototypes_order(): void
    {
        $rows = $this->seeded();

        // Sidebar order: top level by position, children by position under their parent.
        $ordered = [];
        $top = array_filter($rows, fn (array $row) => $row['parent_id'] === null);
        usort($top, fn (array $a, array $b) => $a['position'] <=> $b['position']);
        foreach ($top as $row) {
            $children = array_filter($rows, fn (array $child) => $child['parent_id'] === $row['id']);
            usort($children, fn (array $a, array $b) => $a['position'] <=> $b['position']);
            foreach ($children ?: [$row] as $leaf) {
                $ordered[] = $leaf['url'];
            }
        }

        // the platform's links in the platform's order; a product's own links (Custom modules) sit among them
        $this->assertSame(self::URLS, array_values(array_filter($ordered, fn ($url) => in_array($url, self::URLS, true))));
    }

    public function test_the_system_panel_has_the_prototypes_group_headings(): void
    {
        $rows = $this->seeded();
        $system = array_values(array_filter($rows, fn (array $row) => $row['title'] === 'System'))[0];
        $this->assertSame('panel', $system['display_mode']);

        $children = array_values(array_filter($rows, fn (array $row) => $row['parent_id'] === $system['id']));
        usort($children, fn (array $a, array $b) => $a['position'] <=> $b['position']);
        $headings = array_values(array_unique(array_column($children, 'group_label')));

        $this->assertSame(['Monitoring', 'Messaging', 'Content'], $headings);
    }
}
