<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\DB;

class UsersDeactivateService
{
    public function execute(array $data, array $params): array
    {
        $model = UsersInOrganization::reachable()->where('uuid', $params['uuid'])->first();
        if (! $model) {
            throw new \Exception(__('messages.not_found', ['resource' => 'User']));
        }

        app(SignInDetailsGuard::class)->check($model, ['status_id' => StatusesModel::INACTIVE]);
        DB::transaction(fn () => $model->update(['status_id' => StatusesModel::INACTIVE]));

        return Helpers::success($model->fresh(), __('messages.user_deactivated'));
    }
}
