<?php

namespace App\Platform\Modules;

use App\Modules\Kernel\Access\Permissions\PermissionsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Organizations\Organizations\OrganizationBackfill;
use Illuminate\Database\Seeder;

class SystemSeeder extends Seeder
{
    public function run()
    {

        $seeders = [];

        // each enabled module's own Seeders/{Module}Seeder, Kernel first, then Core, then Custom.
        foreach (ModuleRegistry::enabled() as $module => $config) {
            $filePath = base_path("{$config['path']}/Seeders/{$module}Seeder.php");
            if (! file_exists($filePath)) {
                continue;
            }
            $namespace = "{$config['namespace']}\\Seeders\\{$module}Seeder";
            $seeders[] = $namespace;
        }

        // what the catalog held before this run: a permission not in it is new (a module added since the last seed, or
        // a new action), and the main roles whose defaults list it get it below; one that was there and is missing from
        // a role was taken away, and stays away.
        $before = PermissionsModel::query()->pluck('name')->all();

        $this->call($seeders);

        // module seeders insert with the query builder, so fill organization_id afterwards.
        OrganizationBackfill::run();

        echo "Seeding Permissions ... \n\n";

        // Assign ALL permissions to DEVELOPER role via JSON column (no DELETE needed)
        $allPermissionNames = PermissionsModel::query()->pluck('name')->toArray();
        $devRole = RolesModel::find(RolesModel::DEVELOPER);
        $devRole->permissions = $allPermissionNames;
        $devRole->save();

        // Editor, Viewer and a product's main roles keep their sets on a re-seed: they gain only the permissions new in
        // this run that their defaults list. Then Owner / Admin follow the catalog as it stands now, empty sets are
        // filled, and organization copies gain what their shared row gained.
        MainRoles::grantNewPermissions(array_values(array_diff($allPermissionNames, $before)));
        MainRoles::syncPermissions();

        echo 'Seeding Permissions Completed ('.count($allPermissionNames)." permissions assigned) \n\n";
    }
}
