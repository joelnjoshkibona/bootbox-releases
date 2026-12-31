<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use Closure;
use Illuminate\Support\Facades\Auth;

/** What an approved request changes is the change of the user who asked: with their name and by their rights as they are then. */
trait RunsAsRequester
{
    /**
     * The user who asked, when they may still do it; else why not.
     *
     * @param  list<string>  $permissions  one of them is enough; none: not asked here
     */
    protected function requester(RequestsModel $request, array $permissions = [], ?int $locationId = null): UsersModel|string
    {
        $user = UsersModel::query()->find($request->requester_id);
        if ($user === null || (string) $user->status_id !== StatusesModel::ACTIVE) {
            return __('The user who asked is not active any more.');
        }
        foreach ($permissions as $permission) {
            if (EffectivePermissionService::instance()->allows($user, $permission, $locationId, CurrentOrganization::instance()->id())) {
                return $user;
            }
        }

        return $permissions === [] ? $user : __('The user who asked may no longer do this.');
    }

    /** Runs the work as the user who asked. */
    protected static function as(UsersModel $user, Closure $work): mixed
    {
        $decider = Auth::user();
        Auth::setUser($user);
        try {
            return $work();
        } finally {
            $decider ? Auth::setUser($decider) : Auth::forgetUser();
        }
    }
}
