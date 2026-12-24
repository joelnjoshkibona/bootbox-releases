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

        $this->call($seeders);

        // module seeders insert with the query builder, so fill organization_id afterwards.
        OrganizationBackfill::run();

        echo "Seeding Permissions ... \n\n";

        // Assign ALL permissions to DEVELOPER role via JSON column (no DELETE needed)
        $allPermissionNames = PermissionsModel::query()->pluck('name')->toArray();
        $devRole = RolesModel::find(RolesModel::DEVELOPER);
        $devRole->permissions = $allPermissionNames;
        $devRole->save();

        // Owner / Admin / Editor / Viewer follow the permission catalog as it stands now.
        MainRoles::syncPermissions();

        echo 'Seeding Permissions Completed ('.count($allPermissionNames)." permissions assigned) \n\n";
    }
}
