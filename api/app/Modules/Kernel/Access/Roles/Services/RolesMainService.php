<?php

namespace App\Modules\Kernel\Access\Roles\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Platform\Support\Helpers;

/**
 * GET /roles/main: the main roles a member can hold, the platform's then the product's, in order, for the
 * main-role pickers (invite, change main role), View as's role preview and the Users filter. Names and descriptions only.
 */
class RolesMainService
{
    public function execute(): array
    {
        $product = array_flip(MainRoles::productKeys());
        $rows = [];
        foreach (MainRoles::roles() as $key => [$name, $description]) {
            $rows[] = [
                'key' => $key,
                'name' => $name,
                'description' => $description,
                'product' => isset($product[$key]),
                'owner_only' => $key === RolesModel::OWNER,
                'previewable' => $key !== RolesModel::OWNER,
            ];
        }

        return Helpers::success($rows);
    }
}
