<?php

namespace App\Modules\Kernel\Content\Menus\Services;

use App\Modules\Kernel\Content\Menus\MenusModel;
use App\Platform\Support\Helpers;

/**
 * Menus is a tree, not a paginated table -- this returns the FULL nested
 * structure ordered by position, not the generic filtered/sorted/paginated
 * list shape every other module's ListService produces.
 *
 * Deliberately NOT permission-filtered here: this project's permission
 * model is location-scoped (user_locations rows with granted/denied
 * overrides cascading to role permissions -- see
 * ApplicationServiceProvider::checkRowGrants()/hasLocationPermission()),
 * not a flat per-user permission list a stateless service can safely
 * re-derive without a location context. The frontend already resolves the
 * current user's effective permission list correctly at login and filters
 * the sidebar with it (see FRONTEND/src/components/layout/AppSidebar.vue) --
 * this endpoint serves the raw, permission-ANNOTATED tree (each entry keeps
 * its own `permission` field) for that existing, already-correct client-side
 * filter to keep working against, sourced from the database instead of a
 * static JSON import. Route-level gating (auth:sanctum for the sidebar's own
 * call, Menus.list for the admin management UI's) is the real access
 * control; this service itself doesn't need two different response shapes.
 */
class MenusListService
{
    /** @param  bool  $includeInactive  Menu Management also lists hidden menus (is_active = false) */
    public function execute(array $data = [], bool $includeInactive = false): array
    {
        $tree = $this->buildTree(null, $includeInactive);

        return Helpers::success($tree, 'Records fetched successfully');
    }

    protected function buildTree(?int $parentId, bool $includeInactive = false): array
    {
        $rows = MenusModel::query()
            ->where('parent_id', $parentId)
            ->when(! $includeInactive, fn ($q) => $q->where('is_active', true))
            ->orderBy('position')
            ->get();

        return $rows->map(function (MenusModel $row) use ($includeInactive) {
            $data = $row->toArray();
            $data['children'] = $this->buildTree($row->id, $includeInactive);

            return $data;
        })->all();
    }
}
