<?php

namespace App\Modules\Core\Access\ViewAs;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use Illuminate\Support\Facades\DB;

/** The "view as" object the banner reads: GET /view-as/current and /profile.view_as. */
class ViewAsPresenter
{
    /**
     * @return array{mode: string, name: string, role: string|null, role_label: string|null, custom_roles: string[], location: array{uuid: string, name: string}|null, started_at: string|null}
     */
    public static function current(ImpersonationSessionsModel $session): array
    {
        $location = $session->location_id ? LocationsModel::withoutGlobalScopes()->find($session->location_id) : null;

        return $session->mode === ImpersonationSessionsModel::MODE_USER
            ? self::user($session, $location)
            : self::role($session, $location);
    }

    private static function user(ImpersonationSessionsModel $session, ?LocationsModel $location): array
    {
        $user = $session->viewedUser;
        $mainRoleId = Organizations::mainRoleId($user, (int) $session->organization_id);
        $main = $mainRoleId ? RolesModel::withoutGlobalScopes()->find($mainRoleId) : null;

        // Custom roles held in this organization (at the location when the session names one).
        $rows = Organizations::assignments($user, (int) $session->organization_id)
            ->when($location, fn ($q) => $q->whereIn('location_id', DB::table('location_closures')->where('descendant_id', $location->id)->select('ancestor_id')))
            ->get();
        $customIds = $rows->flatMap(fn (UserLocationsModel $row) => $row->roles ?? [])->unique()->all();

        return [
            'mode' => ImpersonationSessionsModel::MODE_USER,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $main ? RolesModel::keyFor($main->name) : null,
            'role_label' => $main?->name,
            'custom_roles' => RolesModel::withoutGlobalScopes()->whereIn('id', $customIds)->orderBy('name')->pluck('name')->all(),
            'location' => self::location($location),
            'started_at' => $session->started_at?->toIso8601String(),
        ];
    }

    private static function role(ImpersonationSessionsModel $session, ?LocationsModel $location): array
    {
        $key = (string) $session->viewed_main_role;
        $mainLabel = MainRoles::roles()[$key][0] ?? ucfirst($key); // a product's main role by its declared name
        $custom = $session->viewed_role_id ? RolesModel::withoutGlobalScopes()->find($session->viewed_role_id) : null;
        $at = $location && $location->parent_id ? ' '.__('messages.view_as_at').' '.$location->name : '';

        return [
            'mode' => ImpersonationSessionsModel::MODE_ROLE,
            'name' => $custom ? $custom->name.$at : $mainLabel.$at,
            'email' => null,
            'role' => $key,
            'role_label' => $mainLabel,
            'custom_roles' => $custom ? [$custom->name] : [],
            'location' => self::location($location),
            'started_at' => $session->started_at?->toIso8601String(),
        ];
    }

    private static function location(?LocationsModel $location): ?array
    {
        return $location ? ['uuid' => $location->uuid, 'name' => $location->name] : null;
    }
}
