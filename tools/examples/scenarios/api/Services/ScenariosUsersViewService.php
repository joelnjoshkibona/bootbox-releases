<?php

namespace App\Modules\Custom\Work\Scenarios\Services;

use App\Modules\Kernel\Users\Users\Services\UsersViewService;
use App\Modules\Kernel\Users\Users\UsersModel;

/** A user's page without when their password was set: the product keeps that to itself. */
class ScenariosUsersViewService extends UsersViewService
{
    public function afterFetch(array $validParams, UsersModel $model): array
    {
        $data = parent::afterFetch($validParams, $model);
        unset($data['password_set_at']);

        return $data;
    }
}
