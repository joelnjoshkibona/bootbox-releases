<?php

namespace App\Modules\Kernel\Organizations\Organizations\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Organizations\Organizations\OrganizationSettings;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\System\Settings\SettingsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/** The organization object the org picker and switcher read: { uuid, name, slug, initial, accent, accent_tokens, role, role_name, last_used_at, opens_at_start, app_lock_minutes }. */
class OrganizationPresenter
{
    /**
     * @param  Collection<int, LocationsModel>  $organizations
     * @return list<array<string, mixed>>
     */
    public function present(UsersModel $user, Collection $organizations): array
    {
        $ids = $organizations->pluck('id')->all();
        [$roles, $roleNames] = $this->mainRoleKeys($user, $ids);
        $accents = $this->accents($ids);
        $locks = $this->locks($ids);
        $lastUsed = $this->lastUsed($user, $ids);

        return $organizations->map(fn (LocationsModel $organization) => [
            'uuid' => $organization->uuid,
            'name' => $organization->name,
            'slug' => $organization->slug,
            'initial' => mb_strtoupper(mb_substr(trim($organization->name), 0, 1)),
            'accent' => $accents[$organization->id]['accent'] ?? null,
            // the derived tokens every client paints (null: the product default)
            'accent_tokens' => $accents[$organization->id]['tokens'] ?? null,
            // the developer reaches every organization without an assignment there.
            'role' => $roles[$organization->id] ?? ((string) $user->id === UsersModel::DEVELOPER ? 'developer' : null),
            // the role's own name, for a product's main role the apps have no translation of ("Plant Manager")
            'role_name' => $roleNames[$organization->id] ?? null,
            'last_used_at' => $lastUsed[$organization->id] ?? null,
            // the one "/" opens, when the user ticked "Open the last one I used next time".
            'opens_at_start' => (bool) $user->open_last_organization && (int) $user->last_organization_id === (int) $organization->id,
            // minutes away before the phone app locks; 0 = off (the owner's setting)
            'app_lock_minutes' => $locks[$organization->id] ?? 0,
        ])->values()->all();
    }

    /**
     * [organization id => the main role key (owner|admin|editor|viewer, or a product's), organization id => its name]
     * on the user's primary row there.
     */
    private function mainRoleKeys(UsersModel $user, array $organizationIds): array
    {
        $rows = UserLocationsModel::query()
            ->join('locations', 'locations.id', '=', 'user_locations.location_id')
            ->where('user_locations.user_id', $user->id)
            ->whereIn('locations.organization_id', $organizationIds)
            ->orderByDesc('user_locations.is_primary')->orderBy('user_locations.created_at')
            ->get(['user_locations.role_id', 'locations.organization_id as org_id']);

        $names = RolesModel::withoutGlobalScopes()->whereIn('id', $rows->pluck('role_id')->filter())->pluck('name', 'id');

        $keys = [];
        $labels = [];
        foreach ($rows as $row) {
            $keys[$row->org_id] ??= isset($names[$row->role_id]) ? RolesModel::keyFor($names[$row->role_id]) : null;
            $labels[$row->org_id] ??= $names[$row->role_id] ?? null;
        }

        return [$keys, $labels];
    }

    /** organization id => ISO time the user last entered it, from the primary row there. */
    private function lastUsed(UsersModel $user, array $organizationIds): array
    {
        $rows = UserLocationsModel::query()
            ->join('locations', 'locations.id', '=', 'user_locations.location_id')
            ->where('user_locations.user_id', $user->id)
            ->whereIn('locations.organization_id', $organizationIds)
            ->whereNotNull('user_locations.last_entered_at')
            ->orderByDesc('user_locations.is_primary')->orderBy('user_locations.created_at')
            ->get(['user_locations.last_entered_at', 'locations.organization_id as org_id']);

        $times = [];
        foreach ($rows as $row) {
            $times[$row->org_id] ??= Carbon::parse($row->last_entered_at)->toIso8601String();
        }

        return $times;
    }

    /** organization id => the owner's `app_lock_minutes` setting (0 when never set). */
    private function locks(array $organizationIds): array
    {
        $locks = [];
        $rows = SettingsModel::withoutGlobalScopes()->where('key', 'app_lock_minutes')->whereIn('organization_id', $organizationIds)->get();
        foreach ($rows as $row) {
            $locks[$row->organization_id] = (int) ($row->value ?? $row->default_value ?? 0);
        }

        return $locks;
    }

    /** organization id => ['accent' => key or #rrggbb, 'tokens' => derived tokens] from its `branding` setting. */
    private function accents(array $organizationIds): array
    {
        $accents = [];
        $rows = SettingsModel::withoutGlobalScopes()->where('key', 'branding')->whereIn('organization_id', $organizationIds)->get();

        foreach ($rows as $row) {
            $branding = $row->value ?? $row->default_value;
            $value = $branding ? (array) SettingsModel::castValue($branding, 'json') : [];
            $accents[$row->organization_id] = ['accent' => $value['accent'] ?? null, 'tokens' => OrganizationSettings::tokensOf($value)];
        }

        return $accents;
    }
}
