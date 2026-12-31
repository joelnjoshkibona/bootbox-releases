<?php

namespace App\Modules\Kernel\Users\Users\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Eloquent\Builder;

/** a user in the current organization: the primary row carries the main role. */
class UsersInOrganization
{
    /** The user's assignments inside the current organization. */
    public static function rows(int $userId): Builder
    {
        return UserLocationsModel::withoutGlobalScopes()->whereNull('deleted_at')->where('user_id', $userId)
            ->whereIn('location_id', Organizations::locationIdsIn((int) CurrentOrganization::instance()->id()));
    }

    /** Nobody signed in (a command, a seeder) or the platform's developer: the organization's limits are not theirs. */
    public static function actorIsPlatform(): bool
    {
        return auth()->id() === null || (string) auth()->id() === (string) UsersModel::DEVELOPER;
    }

    /**
     * The users the acting user may open or change: those of the current organization, inside their own locations. Every
     * service that finds a user by the address's uuid starts here, so a user of another organization is not found.
     *
     * @return Builder<UsersModel>
     */
    public static function reachable(): Builder
    {
        return self::actorIsPlatform() ? UsersModel::query() : UsersModel::applyRecordScope(UsersModel::query());
    }

    public static function primaryRow(int $userId): ?UserLocationsModel
    {
        return self::rows($userId)->where('is_primary', true)->first();
    }

    /** The main role key (owner, admin, editor, viewer) of a user in the current organization. */
    public static function mainRoleKey(int $userId): ?string
    {
        $row = self::primaryRow($userId);
        $name = $row ? RolesModel::withoutGlobalScopes()->whereKey($row->role_id)->value('name') : null;

        return $name ? RolesModel::keyFor($name) : null;
    }

    /**
     * Where a main role stands: Owner, Admin, Editor, the product's main roles, then Viewer (lower is above). Nobody acts on
     * a user whose main role is above theirs. No main role is below every one.
     */
    public static function rank(?string $key): int
    {
        $keys = array_merge([RolesModel::OWNER, RolesModel::ADMIN, RolesModel::EDITOR], MainRoles::productKeys(), [RolesModel::VIEWER]);
        $at = $key === null ? false : array_search($key, $keys, true);

        return $at === false ? count($keys) : (int) $at;
    }

    public static function isOwner(int $userId): bool
    {
        return self::mainRoleKey($userId) === RolesModel::OWNER;
    }

    public static function ownerCount(): int
    {
        return self::countHolding(RolesModel::OWNER);
    }

    /** How many users of the current organization have this main role. */
    public static function countHolding(string $key): int
    {
        return UserLocationsModel::withoutGlobalScopes()->whereNull('deleted_at')->where('is_primary', true)
            ->whereIn('location_id', Organizations::locationIdsIn((int) CurrentOrganization::instance()->id()))
            ->where('role_id', MainRoles::idFor($key))->count();
    }

    public static function actor(): ?UsersModel
    {
        $user = auth()->user();

        return $user instanceof UsersModel ? $user : null;
    }
}
