<?php

namespace App\Modules\Custom\Work\Scenarios\Services;

use App\Modules\Kernel\Access\Auth\Services\Auth\LoginService;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Validation\ValidationException;

/**
 * The sign-in form's Gate field (the web's and the phone's extendModule('Auth')): left empty it asks nothing; filled
 * in, it must be the gate code of a location the user works at.
 */
class ScenariosLoginService extends LoginService
{
    protected function checkExtra(UsersModel $user, array $extra): void
    {
        $gate = strtoupper(trim((string) ($extra['gate'] ?? '')));
        if ($gate === '') {
            return;
        }
        $ids = $user->userLocations()->pluck('location_id');
        if (! LocationsModel::query()->withoutGlobalScopes()->whereIn('id', $ids)->where('gate_code', $gate)->exists()) {
            throw ValidationException::withMessages(['gate' => [__('This gate is not at any of your locations.')]]);
        }
    }
}
