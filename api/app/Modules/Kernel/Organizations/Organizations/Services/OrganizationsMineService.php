<?php

namespace App\Modules\Kernel\Organizations\Organizations\Services;

use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Auth;

/** GET /organizations/mine: every organization the signed-in user belongs to (the developer: all), by name. */
class OrganizationsMineService
{
    public function execute(array $data = []): array
    {
        return $this->process($data);
    }

    public function process(array $data): array
    {
        /** @var UsersModel $user */
        $user = Auth::user();

        $organizations = Organizations::query()
            ->when((string) $user->id !== UsersModel::DEVELOPER, fn ($query) => $query->whereIn('id', Organizations::idsFor($user)))
            ->orderBy('name')
            ->get();

        return (new OrganizationPresenter)->present($user, $organizations);
    }
}
