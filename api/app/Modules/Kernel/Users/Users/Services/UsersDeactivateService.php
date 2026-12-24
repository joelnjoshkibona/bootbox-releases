<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\Helpers;

class UsersDeactivateService
{
    public function execute(array $data, array $params): array
    {
        $model = UsersModel::where('uuid', $params['uuid'])->first();
        if (! $model) {
            throw new \Exception(__('messages.not_found', ['resource' => 'User']));
        }

        $model->update(['status_id' => StatusesModel::INACTIVE]);

        return Helpers::success($model->fresh(), __('messages.user_deactivated'));
    }
}
