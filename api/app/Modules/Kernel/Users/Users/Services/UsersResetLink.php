<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Access\Auth\ForcePasswordResetModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * A link to set a new password, sent by an administrator: to whom it may go, and who waits for one. A user waits for a new
 * password while their account is pending and a link sent to them is not used yet (expired or not); a pending user with
 * no such link has not joined yet (an invitation).
 */
class UsersResetLink
{
    /**
     * The newest link not used yet of each of these users, by user id.
     *
     * @param  list<int>  $userIds
     * @return Collection<int, ForcePasswordResetModel>
     */
    public function open(array $userIds): Collection
    {
        return ForcePasswordResetModel::query()->whereIn('user_id', $userIds ?: [0])->whereNull('consumed_at')
            ->get()->sortBy('created_at')->keyBy('user_id');
    }

    /** A subquery for whereExists() on users: the user has a link not used yet. */
    public static function openLink(): \Closure
    {
        $t = ForcePasswordResetModel::TABLE;

        return fn ($q) => $q->selectRaw('1')->from($t)->whereColumn("{$t}.user_id", 'users.id')->whereNull("{$t}.consumed_at")->whereNull("{$t}.deleted_at");
    }

    /** Why the signed-in user may not send this user a link, or null. Asked before it is sent, and again when a request is approved. */
    public function refusal(UsersModel $user): ?string
    {
        $row = UsersInOrganization::primaryRow((int) $user->id);
        $waiting = $this->open([(int) $user->id])->has((int) $user->id);

        return $this->why([
            'id' => (int) $user->id,
            'name' => (string) $user->name,
            'email' => $user->email,
            'status_id' => $user->status_id,
            'in_organization' => $row !== null,
            'main_role' => UsersInOrganization::mainRoleKey((int) $user->id),
            'main_role_label' => $row ? (string) RolesModel::withoutGlobalScopes()->whereKey($row->role_id)->value('name') : null,
            'waiting' => $waiting,
        ]);
    }

    /**
     * The same, from what a list row already knows of the user.
     *
     * @param  array{id: int, name: string, email: ?string, status_id: mixed, in_organization: bool, main_role: ?string, main_role_label: ?string, waiting: bool}  $user
     */
    public function why(array $user, ?string $actorRole = null): ?string
    {
        $first = strtok(trim($user['name']), ' ') ?: $user['name'];
        if (Auth::id() !== null && (int) Auth::id() === $user['id']) {
            return __('users.resetLink.self');
        }
        if (! $user['in_organization']) {
            return __('users.resetLink.left');
        }
        $actorRole ??= Auth::id() !== null ? UsersInOrganization::mainRoleKey((int) Auth::id()) : null;
        if (Auth::id() !== null && UsersInOrganization::rank($user['main_role']) < UsersInOrganization::rank($actorRole)) {
            return __('users.resetLink.above', ['name' => $first, 'role' => (string) $user['main_role_label']]);
        }
        if ((int) $user['status_id'] === (int) StatusesModel::PENDING && ! $user['waiting']) {
            return __('users.resetLink.notJoined', ['name' => $first]);
        }
        if (trim((string) $user['email']) === '') {
            return __('users.resetLink.noEmail', ['name' => $first]);
        }

        return null;
    }
}
