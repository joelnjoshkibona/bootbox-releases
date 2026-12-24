<?php

namespace App\Modules\Core\Access\ApiKeys\Seeders;

use App\Platform\Support\Helpers;
use Illuminate\Database\Seeder;

/** who may keep API keys, and who sees every key in the organization (owners and admins hold all). */
class ApiKeysSeeder extends Seeder
{
    public function run(): void
    {
        Helpers::saveModuleCRUDPermissions('ApiKeys', ['list', 'create', 'delete']);
        Helpers::savePermission([
            'name' => 'ApiKeys.manageAll',
            'title' => 'Can see and revoke every API key',
            'description' => "Allows user to see and revoke every user's API keys in the organization",
            'module' => 'ApiKeys',
        ]);
    }
}
