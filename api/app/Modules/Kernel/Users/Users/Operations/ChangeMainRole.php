<?php

namespace App\Modules\Kernel\Users\Users\Operations;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Users\Users\Services\UsersInOrganization;
use App\Modules\Kernel\Users\Users\Services\UsersMainRoleService;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Actions\ActionApprovals;
use App\Platform\Actions\ActionGate;
use App\Platform\Actions\KeepsValues;
use App\Platform\Actions\RecordOperation;
use App\Platform\Support\ApplicationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/** Giving a user another main role in the organization. */
class ChangeMainRole implements KeepsValues, RecordOperation
{
    public const KEY = 'changeMainRole';

    public function permissions(): array
    {
        return ['Users.manageRoles'];
    }

    public function subjectType(): string
    {
        return 'Users';
    }

    public function find(string $uuid): Model
    {
        $user = UsersModel::applyRecordScope(UsersModel::query())->where('uuid', $uuid)->firstOrFail();
        abort_unless(UsersInOrganization::primaryRow((int) $user->id) !== null, 404);

        return $user;
    }

    public function label(Model $record): string
    {
        return (string) $record->getAttribute('name');
    }

    public function locationId(Model $record): ?int
    {
        return UsersInOrganization::primaryRow((int) $record->getKey())?->location_id;
    }

    public function now(Model $record): array
    {
        return ['main_role' => UsersInOrganization::mainRoleKey((int) $record->getKey())];
    }

    public function refusal(Model $record): ?string
    {
        return UsersInOrganization::primaryRow((int) $record->getKey()) === null ? __('They are no longer a user of this organization.') : null;
    }

    public function run(Model $record, array $values = []): void
    {
        $answer = app(UsersMainRoleService::class)->execute($values, (string) $record->getAttribute('uuid'));
        if (! ($answer['status'] ?? false)) {
            throw new ApplicationException((string) $answer['message']);
        }
    }

    /**
     * The other forms that carry a role (a user's edit, their place at a location) may not change a main role that waits:
     * they send the user to the one that asks. For who is not a user of the organization yet, see refusalForNew().
     */
    public static function refuseElsewhere(int $userId, int|string|null $roleId): void
    {
        if ($roleId === null || $roleId === '') {
            return;
        }
        $row = UsersInOrganization::primaryRow($userId) ?? UsersInOrganization::rows($userId)->first();
        if ($row === null) {
            $why = UsersInOrganization::actorIsPlatform() ? self::refusalForNew($roleId) : __("This user doesn't belong to the organization. Invite them first.");
            if ($why !== null) {
                throw new ApplicationException($why, ['role_id' => $why]);
            }

            return;
        }
        if ((int) $row->role_id === (int) $roleId) {
            return;
        }
        if (($why = self::ownerRefusal($roleId, $row->role_id)) !== null) {
            throw new ApplicationException($why, ['role_id' => $why]);
        }
        $user = UsersModel::query()->whereKey($userId)->first();
        if ($user !== null && ActionGate::holds('Users', self::KEY, $user)) {
            $why = __('Changing a main role needs approval: change it from the Users list, to send it for approval.');
            throw new ApplicationException($why, ['role_id' => $why]);
        }
    }

    /** Why a new user may not start with this main role: an Admin straight away would get round the approval. Or null. */
    public static function refusalForNew(int|string|null $roleId): ?string
    {
        if (($why = self::ownerRefusal($roleId, null)) !== null) {
            return $why;
        }
        // whether it waits at all, wherever they would work: there is no user yet to ask it about
        $refused = Auth::id() !== null && (int) $roleId === (int) MainRoles::idFor(RolesModel::ADMIN)
            && in_array('Users.'.self::KEY, app(ActionApprovals::class)->waiting(), true);

        return $refused ? __('Making someone an Admin needs approval. Add them as an Editor, then change their main role in the Users list to send it for approval.') : null;
    }

    /** The Owner's rules, as the main role form has them: only an Owner makes or changes one, and the last one stays. */
    private static function ownerRefusal(int|string|null $to, int|string|null $from): ?string
    {
        $makes = self::isOwnerRole($to);
        $changes = self::isOwnerRole($from);
        if ($makes === $changes || UsersInOrganization::actorIsPlatform()) {
            return null;
        }
        if (! UsersInOrganization::isOwner((int) Auth::id())) {
            return __('Only an owner can change an owner\'s role or make someone an owner.');
        }

        return $changes && UsersInOrganization::ownerCount() <= 1 ? __('The last owner cannot be demoted.') : null;
    }

    private static function isOwnerRole(int|string|null $roleId): bool
    {
        return $roleId !== null && (bool) RolesModel::withoutGlobalScopes()->whereKey($roleId)->first()?->isOwner();
    }
}
