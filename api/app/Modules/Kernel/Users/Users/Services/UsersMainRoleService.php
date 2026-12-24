<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Users\Users\Operations\ChangeMainRole;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Actions\ActionApprovals;
use App\Platform\Actions\ActionGate;
use App\Platform\Actions\PendingSave;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\DB;

/** PUT /users/{uuid}/main-role: changes the main role on the user's primary row in this organization. */
class UsersMainRoleService
{
    public function execute(array $data, string $uuid): array
    {
        $validData = validator($data, ['main_role' => ['required', 'string', 'in:'.implode(',', array_keys(MainRoles::roles()))]])->validate();
        $user = UsersModel::applyRecordScope(UsersModel::query())->where('uuid', $uuid)->first();
        $row = $user ? UsersInOrganization::primaryRow($user->id) : null;
        if (! $user || ! $row) {
            return Helpers::error('Record not found', 404);
        }

        $actor = UsersInOrganization::actor();
        $actorIsOwner = $actor && UsersInOrganization::isOwner($actor->id);
        $current = UsersInOrganization::mainRoleKey($user->id);
        $target = $validData['main_role'];

        if (($current === 'owner' || $target === 'owner') && ! $actorIsOwner) {
            return Helpers::error('Only an owner can change an owner\'s role or make someone an owner.', 403);
        }
        if ($current === 'owner' && $target !== 'owner' && UsersInOrganization::ownerCount() <= 1) {
            return Helpers::error('The last owner cannot be demoted.', 422);
        }

        if ($current !== $target && ActionGate::holds('Users', ChangeMainRole::KEY, $user)) {
            $name = fn (?string $key) => $key === null ? null : (MainRoles::roles()[$key][0] ?? $key);

            return app(ActionApprovals::class)->save(new PendingSave('Users', ChangeMainRole::KEY, $user, self::class, ['main_role' => $target], [], [
                ['label' => 'users.import.mainRole', 'field' => 'main_role', 'kind' => 'text', 'was' => $name($current), 'now' => $name($target)],
            ]));
        }
        if ($current !== $target) {
            DB::transaction(function () use ($row, $target, $user) {
                $roleId = MainRoles::idFor($target);
                // The primary row's model event writes the one activity-log entry (HasHistory).
                $row->forceFill(['role_id' => $roleId, 'updated_by_id' => auth()->id()])->save();
                // The user's other rows here carry the same main role (the seeded convention); a bulk update logs nothing more.
                UsersInOrganization::rows($user->id)->where('is_primary', false)->update(['role_id' => $roleId]);
            });
            app(EffectivePermissionService::class)->bump();
        }

        return Helpers::success(app(UsersListService::class)->rowFor($user->id), 'Main role updated');
    }
}
