<?php

namespace App\Modules\Core\Access\ViewAs\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\Locations\Services\LocationContextService;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\Search\SearchScopes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * GET /view-as/users: who the dialog's "A user" tab can pick. Members of the current
 * organization inside the caller's locations (the Users scope), never the caller, the developer or
 * system accounts. Empty search lists the first page by name.
 */
class ViewAsUsersService
{
    public function execute(array $data): array
    {
        return $this->process($this->validateData($data));
    }

    protected function validateData(array $data): array
    {
        return validator($data, [
            'search' => ['nullable', 'string', 'max:100'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ])->validate();
    }

    public function process(array $data): array
    {
        $caller = Auth::user();
        $search = trim((string) ($data['search'] ?? ''));
        $organizationId = (int) CurrentOrganization::instance()->id();

        $users = SearchScopes::users(UsersModel::query())
            ->where('users.id', '!=', $caller->id)
            ->when($search !== '', function ($query) use ($search) {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('users.name', 'like', $like)
                    ->orWhere('users.email', 'like', $like)
                    ->orWhere('users.username', 'like', $like)
                    ->orWhere('users.phone', 'like', $like));
            })
            ->orderBy('users.name')->orderBy('users.id')
            ->limit((int) ($data['limit'] ?? 20))
            ->get();

        $accessible = app(LocationContextService::class)->getUserAccessibleLocations($caller, true);
        $rows = UserLocationsModel::query()
            ->whereIn('user_id', $users->pluck('id'))
            ->whereIn('location_id', LocationsModel::query()->select('id')->where('organization_id', $organizationId))
            ->orderByDesc('is_primary')->orderBy('created_at')
            ->get()->groupBy('user_id');
        $locations = LocationsModel::query()->whereIn('id', $rows->flatten()->pluck('location_id')->unique())->get()->keyBy('id');
        $roles = RolesModel::withoutGlobalScopes()->whereIn('id', $rows->flatten()->pluck('role_id')->filter()->unique())->get()->keyBy('id');

        return $users->map(function (UsersModel $user) use ($rows, $locations, $roles, $accessible) {
            $mine = $rows->get($user->id, collect());
            $role = $roles->get($mine->first()?->role_id);
            $visible = $mine->filter(fn ($row) => in_array($row->location_id, $accessible) && $locations->has($row->location_id));
            $primary = $visible->firstWhere('is_primary', true);

            return [
                'uuid' => $user->uuid,
                'name' => $user->name,
                'initials' => $this->initials((string) $user->name),
                'role' => $role ? RolesModel::keyFor($role->name) : null,
                'role_label' => $role?->name,
                'primary_location' => $primary ? $this->location($locations[$primary->location_id]) : null,
                'locations' => $visible->map(fn ($row) => $this->location($locations[$row->location_id]))->unique('uuid')->values()->all(),
            ];
        })->values()->all();
    }

    private function location(LocationsModel $location): array
    {
        return ['uuid' => $location->uuid, 'name' => $location->name];
    }

    private function initials(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name), -1, PREG_SPLIT_NO_EMPTY);

        return Str::upper(implode('', array_map(fn ($p) => Str::substr($p, 0, 1), array_slice($parts, 0, 2))));
    }
}
