<?php

namespace App\Modules\Kernel\Users\UserLocations\Services;

use App\Modules\Kernel\Access\Auth\Permissions\EffectivePermissionService;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\Services\UsersInOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\Helpers;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Takes a user off a location, and with their last one out of the organization. The one place that does it, whichever
 * route asks (the Locations page, the user's own locations, the assignments), so both can wait for approval:
 * Users.removeFromLocation and Users.removeFromOrganization. A user who removes themselves does not wait.
 */
class UserRemovalService
{
    public const MODULE = 'Users';

    public const FROM_LOCATION = 'removeFromLocation';

    public const FROM_ORGANIZATION = 'removeFromOrganization';

    private const ONLY_OWNER = 'They are the only Owner. Make another user an Owner first.';

    /** @return array the response envelope: done, 422 when it cannot be, 409 when it waits for approval */
    public function execute(UserLocationsModel $row, string $done = 'Removed from the location'): array
    {
        $user = UsersModel::query()->find($row->user_id);
        $last = $user !== null && $this->others($row)->isEmpty();
        $why = $last ? $this->organizationRefusal($user) : $this->locationRefusal($row);
        if ($why !== null) {
            return Helpers::error($why, 422, ['user' => [$why]]);
        }
        if ($held = $last ? $this->held(self::FROM_ORGANIZATION, 'Users', $user, $user->id) : $this->held(self::FROM_LOCATION, 'UserLocations', $row, $row->user_id)) {
            return $held;
        }
        $last ? $this->fromOrganization($user) : $this->fromLocation($row);

        return Helpers::success(null, $done);
    }

    /** Takes a user out of the organization, from however many locations (the user's page). The same answers as execute(). */
    public function removeUser(UsersModel $user): array
    {
        if (($why = $this->organizationRefusal($user)) !== null) {
            return Helpers::error($why, 422, ['user' => [$why]]);
        }
        if ($held = $this->held(self::FROM_ORGANIZATION, 'Users', $user, $user->id)) {
            return $held;
        }
        $this->fromOrganization($user);

        return Helpers::success(null, 'Removed from the organization');
    }

    /** The 409 answer while this removal waits for approval, or null. A user who removes themselves does not wait. */
    private function held(string $key, string $subject, UsersModel|UserLocationsModel $record, int|string $userId): ?array
    {
        if ((int) $userId === (int) Auth::id() || ! ActionGate::holds(self::MODULE, $key, $record)) {
            return null;
        }
        $answer = ActionGate::refusal();
        $answer['data'] += ['action' => self::MODULE.".{$key}", 'subject_type' => $subject, 'subject_id' => $record->uuid];

        return $answer;
    }

    /** Why the user cannot be taken off this location, or null. */
    public function locationRefusal(UserLocationsModel $row): ?string
    {
        $others = $this->others($row);
        if ($others->isEmpty()) {
            return __('This is their only location in the organization. Remove them from the organization instead.');
        }
        // the main role goes with the primary location: the oldest of the others becomes it
        $ownerRole = MainRoles::idFor(RolesModel::OWNER);
        $staysOwner = $others->contains(fn ($o) => $o->is_primary) || (int) $this->oldest($others)->role_id === $ownerRole;

        return $row->is_primary && (int) $row->role_id === $ownerRole && ! $staysOwner && UsersInOrganization::ownerCount() <= 1 ? __(self::ONLY_OWNER) : null;
    }

    /** Why the user cannot be removed from the organization, or null. */
    public function organizationRefusal(UsersModel $user): ?string
    {
        if (! UsersInOrganization::rows((int) $user->id)->exists()) {
            return __('They are not in the organization any more.');
        }

        if (! UsersInOrganization::isOwner((int) $user->id)) {
            return null;
        }
        if (UsersInOrganization::ownerCount() <= 1) {
            return __(self::ONLY_OWNER);
        }

        return Auth::id() !== null && ! UsersInOrganization::isOwner((int) Auth::id()) ? __('Only an Owner can remove another Owner.') : null;
    }

    /** The user keeps their other locations; the primary flag (and with it the main role) moves to the oldest of them. */
    public function fromLocation(UserLocationsModel $row): void
    {
        $others = $this->others($row);
        DB::transaction(function () use ($row, $others) {
            $wasPrimary = (bool) $row->is_primary;
            $row->delete();
            if ($wasPrimary && ! $others->contains('is_primary', true)) {
                $this->oldest($others)->update(['is_primary' => true]);
            }
        });
        app(EffectivePermissionService::class)->bump();
    }

    public function fromOrganization(UsersModel $user): void
    {
        DB::transaction(fn () => UsersInOrganization::rows((int) $user->id)->get()->each->delete());
        app(EffectivePermissionService::class)->bump();
    }

    /** @return Collection<int, UserLocationsModel> the user's other locations in the organization */
    private function others(UserLocationsModel $row): Collection
    {
        return UsersInOrganization::rows((int) $row->user_id)->where('id', '!=', $row->id)->get();
    }

    private function oldest(Collection $rows): UserLocationsModel
    {
        return $rows->sortBy([['created_at', 'asc'], ['id', 'asc']])->first();
    }
}
