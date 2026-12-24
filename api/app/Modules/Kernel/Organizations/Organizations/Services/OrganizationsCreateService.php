<?php

namespace App\Modules\Kernel\Organizations\Organizations\Services;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Events\OrganizationCreated;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Organizations\Organizations\OrganizationSettings;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\ApplicationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * POST /organizations/create: in one transaction, the root location with its slug, the
 * creator's primary assignment there with the Owner main role, and the default settings
 * (branding accent, default blue; two-step verification is not required until the Owner switches it on); then OrganizationCreated, so each module adds what a new
 * organization starts with (approval workflows, ...). The only way a root location is made.
 */
class OrganizationsCreateService
{
    public function execute(array $data)
    {
        DB::beginTransaction();
        try {
            $validData = $this->validateData($data);
            $result = $this->process($validData);
            DB::commit();

            return $result;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    protected function validateData(array $data): array
    {
        $validated = validator($data, [
            'name' => 'required|string|min:2|max:120',
            'slug' => ['required', 'string', 'min:2', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'accent' => ['nullable', 'string', OrganizationSettings::accentRule()],
        ])->validate();

        if (! Organizations::slugAvailable($validated['slug'])) {
            throw ValidationException::withMessages(['slug' => [__('The slug is not available.')]]);
        }

        return $validated;
    }

    public function process(array $data): array
    {
        /** @var UsersModel $user */
        $user = Auth::user();
        $current = CurrentOrganization::instance();

        // Shared rows (the Owner role) and the new root belong to no organization yet, so make them outside any.
        [$organization, $ownerRoleId] = $current->outside(function () use ($data, $user) {
            $organization = LocationsModel::query()->create([
                'name' => $data['name'],
                'code' => strtoupper($data['slug']),
                'slug' => $data['slug'],
                'parent_id' => null,
                'location_type_id' => $this->organizationTypeId(),
                'status_id' => StatusesModel::ACTIVE,
                'created_by_id' => $user->id,
            ]);

            return [$organization, $this->ownerRoleId()];
        });

        $current->run($organization, function () use ($organization, $user, $data, $ownerRoleId) {
            UserLocationsModel::query()->create([
                'user_id' => $user->id,
                'location_id' => $organization->id,
                'role_id' => $ownerRoleId,
                'is_primary' => true, // the main role lives on the member's primary row in the organization
                'roles' => [],
                'created_by_id' => $user->id,
            ]);

            OrganizationSettings::putBranding($data['accent'] ?? OrganizationSettings::defaultAccent());
            // Each module gives the new organization what it starts with (its own Providers/ listen).
            OrganizationCreated::dispatch($organization);
        });

        return (new OrganizationPresenter)->present($user, collect([$organization->fresh()]))[0];
    }

    private function organizationTypeId(): int
    {
        return (int) LocationTypesModel::withoutGlobalScopes()->whereNull('organization_id')->where('code', 'ORG')->value('id');
    }

    /** The shared Owner main role, seeded with the system data; creating an organization without it must fail loudly. */
    private function ownerRoleId(): int
    {
        return MainRoles::sharedIdFor(RolesModel::OWNER)
            ?? throw new ApplicationException(__('The Owner role is missing. Run the system seed (php artisan db:migrate --seed).'));
    }
}
