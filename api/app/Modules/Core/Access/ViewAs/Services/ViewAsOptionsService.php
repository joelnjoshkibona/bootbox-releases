<?php

namespace App\Modules\Core\Access\ViewAs\Services;

use App\Modules\Core\Access\ViewAs\ViewAsRoles;
use App\Modules\Kernel\Access\Auth\Services\Profile\AccessibleLocationsService;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;

/**
 * GET /view-as/options: what the dialog's "A role" tab offers. The organization's custom roles
 * and the locations the caller can reach, in tree order with a depth for indentation.
 */
class ViewAsOptionsService
{
    public function execute(): array
    {
        return $this->process();
    }

    public function process(): array
    {
        $roles = MainRoles::roles();

        return [
            // the main roles a role preview can start from, the platform's (not Owner) then the product's
            'main_roles' => array_map(fn (string $key) => ['key' => $key, 'name' => $roles[$key][0]], ViewAsRoles::previewable()),
            'custom_roles' => RolesModel::where('role_type', 'custom')->orderBy('name')->get(['uuid', 'name'])
                ->map(fn (RolesModel $role) => ['uuid' => $role->uuid, 'name' => $role->name])->all(),
            'locations' => array_map(
                fn (array $row) => ['uuid' => $row['uuid'], 'name' => $row['name'], 'depth' => $row['depth']],
                app(AccessibleLocationsService::class)->execute()
            ),
        ];
    }
}
