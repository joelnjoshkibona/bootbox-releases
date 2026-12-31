<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;

/** The main roles an import may give: the ones the product offers, never Owner. */
class UsersImportRoles
{
    /** @return list<array{id: string, label: string}> */
    public function options(): array
    {
        $roles = MainRoles::roles();

        return array_map(fn (string $key) => ['id' => $key, 'label' => $roles[$key][0]], array_values(array_diff(MainRoles::offered(), [RolesModel::OWNER])));
    }
}
