<?php

namespace App\Platform\Support\Search;

use App\Platform\Http\SelectController;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Modules\ModuleResolver;
use Illuminate\Support\Facades\Gate;

/**
 * GET /search?q=&module=: runs each searchable module's own select search
 * (SelectController::searchQuery, so a term matches exactly what the picker matches), keeps the
 * modules the user may list, and returns the top matches per module as SearchGroups. A module
 * becomes searchable by a "search" entry in its module.json (key, label, icon, list route, title
 * and sub presenters, optional scope and perm when the module's list permission is not {Module}.list), nothing else.
 */
class GlobalSearchService
{
    public const MIN_LENGTH = 2;

    public const PER_GROUP = 5;

    public function execute(array $data): array
    {
        $validated = validator($data, [
            'q' => ['nullable', 'string', 'max:255'],
            'module' => ['nullable', 'string', 'max:60'],
        ])->validate();

        return $this->process(trim((string) ($validated['q'] ?? '')), $validated['module'] ?? null);
    }

    public function process(string $q, ?string $only = null): array
    {
        if (mb_strlen($q) < self::MIN_LENGTH) {
            return [];
        }

        $groups = [];
        foreach ($this->searchable() as $moduleName => $config) {
            if ($only !== null && ! in_array(strtolower($only), [strtolower($config['key']), strtolower($moduleName)], true)) {
                continue;
            }

            $group = $this->group($moduleName, $config, $q);
            if ($group !== null) {
                $groups[] = $group;
            }
        }

        return $groups;
    }

    /** @return array<string, array> module name => search config */
    public function searchable(): array
    {
        // a module is searchable when its module.json has a "search" entry; "rank" orders the groups.
        $out = [];
        foreach (ModuleRegistry::enabled() as $key => $module) {
            if (isset($module['manifest']['search'])) {
                $out[$key] = $module['manifest']['search'];
            }
        }
        uasort($out, fn ($a, $b) => ($a['rank'] ?? 999) <=> ($b['rank'] ?? 999));

        return $out;
    }

    /**
     * What this user can search, in the groups' order.
     *
     * @return list<array{key: string, label: string}>
     */
    public function groups(): array
    {
        $mine = array_filter($this->searchable(), fn (array $config, string $module) => $this->maySearch($module, $config), ARRAY_FILTER_USE_BOTH);

        return array_values(array_map(fn (array $config) => ['key' => $config['key'], 'label' => __($config['label'])], $mine));
    }

    private function maySearch(string $moduleName, array $config): bool
    {
        return Gate::allows('permission', [$config['perm'] ?? "{$moduleName}.list"]);
    }

    private function group(string $moduleName, array $config, string $q): ?array
    {
        $modelClass = ModuleResolver::resolve($moduleName);
        if (! $modelClass || ! $this->maySearch($moduleName, $config)) {
            return null;
        }

        $query = SelectController::searchQuery(
            $modelClass,
            $moduleName,
            SelectController::resolveFormatMethod($moduleName, $moduleName),
            $q
        );
        if (! empty($config['scope'])) {
            $query = SearchScopes::{$config['scope']}($query);
        }

        $total = (clone $query)->count();
        if ($total === 0) {
            return null;
        }

        $table = $query->getModel()->getTable();
        $rows = $query->orderBy($table.'.'.($config['order'] ?? 'name'), ($config['order_dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc')->limit(self::PER_GROUP)->get();

        $subs = ! empty($config['sub']) ? SearchPresenters::{$config['sub']}($rows) : [];

        return [
            'key' => $config['key'],
            'label' => __($config['label']),
            'icon' => $config['icon'],
            'route' => $config['route'],
            'total' => $total,
            'items' => $rows->map(fn ($row, $i) => [
                'id' => $row->uuid ?? $row->id,
                'title' => match ($config['title']) {
                    'requests' => SearchPresenters::requestTitle($row),
                    default => (string) $row->{$config['title']},
                },
                'sub' => $subs[$i] ?? null,
            ])->values()->all(),
        ];
    }
}
