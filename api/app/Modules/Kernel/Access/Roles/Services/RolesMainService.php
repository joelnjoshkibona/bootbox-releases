<?php

namespace App\Modules\Kernel\Access\Roles\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Platform\Support\Helpers;

/**
 * GET /roles/main: the main roles a user can hold, the platform's then the product's, in order, for the
 * main-role pickers (invite, change main role), View as's role preview and the Users filter. Names and descriptions only.
 * `offered` is false for a role the product leaves out (a user who holds it keeps it), `invite` true for the one an
 * invitation starts with.
 */
class RolesMainService
{
    public function execute(): array
    {
        $product = array_flip(MainRoles::productKeys());
        $offered = array_flip(MainRoles::offered());
        $invite = MainRoles::choices()['invite'];
        $rows = [];
        foreach (MainRoles::roles() as $key => [$name, $description]) {
            $rows[] = [
                'key' => $key,
                'name' => $name,
                'description' => $description,
                'product' => isset($product[$key]),
                'owner_only' => $key === RolesModel::OWNER,
                'previewable' => $key !== RolesModel::OWNER && isset($offered[$key]),
                'offered' => isset($offered[$key]),
                'invite' => $key === $invite,
            ];
        }

        return Helpers::success($rows);
    }
}
