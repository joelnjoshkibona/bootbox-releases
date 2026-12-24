<?php

namespace App\Modules\Core\Access\ViewAs\Services;

use App\Modules\Core\Access\ViewAs\ViewAsRoles;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Menus\Services\MenusMineService;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use Illuminate\Validation\Rule;

/**
 * GET /view-as/preview: what a role preview would see, for the dialog's summary box:
 * how many permissions, how far it reaches, which menus show.
 */
class ViewAsPreviewService
{
    public function execute(array $data): array
    {
        return $this->process($this->validateData($data));
    }

    protected function validateData(array $data): array
    {
        return validator($data, [
            'main_role' => ['required', Rule::in(ViewAsRoles::previewable())],
            'role_uuid' => ['nullable', 'uuid', 'exists_in_org:roles,uuid'],
            'location_uuid' => ['nullable', 'uuid', 'exists_in_org:locations,uuid'],
        ])->validate();
    }

    public function process(array $data): array
    {
        $custom = ! empty($data['role_uuid']) ? RolesModel::where('uuid', $data['role_uuid'])->where('role_type', 'custom')->first() : null;
        $location = ! empty($data['location_uuid']) ? LocationsModel::where('uuid', $data['location_uuid'])->first() : null;

        $names = ViewAsRoles::permissionNames($data['main_role'], $custom?->id, $location?->id);

        $menus = collect(app(MenusMineService::class)->build($names))
            ->where('visible', true)->pluck('title')->values()->all();

        $reachesAll = ! $location || ! $location->parent_id || $data['main_role'] === 'admin';

        return [
            'perms_count' => count($names),
            'scope_label' => $reachesAll
                ? (string) CurrentOrganization::instance()->get()?->name
                : __('messages.view_as_scope_below', ['location' => $location->name]),
            'menus' => $menus,
        ];
    }
}
