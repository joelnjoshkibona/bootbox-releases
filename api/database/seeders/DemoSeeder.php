<?php

namespace Database\Seeders;

use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Organizations\Organizations\OrganizationSettings;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Places\LocationTypes\LocationTypesModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersFactory;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The demo organization, as the kit prototype draws it: Kilima Retail with one branch, Amina Juma (Owner, at the
 * root), Omari Mwinyi (Admin, at the root) and Rehema Mrema (Viewer, at the branch), the organization's approval
 * workflows (one per approval-gated action the modules declare) and Amina's delegations to Omari. A product adds its
 * own demo records in its own seeder.
 *
 * Every row is written through its model inside the organization, so organization_id, closures and slugs come from the
 * same code paths as the app. Local only: DatabaseSeeder skips it in testing and production. Every demo password is
 * "password".
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'password';

    public const ORGANIZATION = 'kilima-retail';

    /** The kit prototype's users: email => [name, phone, username, two-step verification]. */
    private const USERS = [
        'amina.juma@kilimaretail.example' => ['Amina Juma', '+255700046102', 'amina.j', true],
        'rehema.mrema@kilimaretail.example' => ['Rehema Mrema', '+255700012844', 'rehema.m', false],
        'omari.mwinyi@kilimaretail.example' => ['Omari Mwinyi', '+255700011707', 'omari.m', true],
    ];

    public const AMINA = 'amina.juma@kilimaretail.example';

    private const REHEMA = 'rehema.mrema@kilimaretail.example';

    public const OMARI = 'omari.mwinyi@kilimaretail.example';

    public function run(): void
    {
        if (Organizations::query()->where('slug', self::ORGANIZATION)->exists()) {
            return; // already seeded
        }

        // Shared rows (main roles, users) belong to no organization; the organization's rows are then written inside it.
        CurrentOrganization::instance()->outside(fn () => DB::transaction(function () {
            $users = $this->seedUsers();
            $this->seedOrganization($users);
        }));
    }

    /** @return array<string, UsersModel> */
    private function seedUsers(): array
    {
        $users = [];
        foreach (self::USERS as $email => [$name, $phone, $username, $twoFactor]) {
            $users[$email] = UsersModel::query()->create([
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'username' => $username,
                'password' => self::PASSWORD,
                'password_set_at' => now(),
                'status_id' => StatusesModel::ACTIVE,
                'created_by_id' => UsersModel::SYSTEM,
            ] + ($twoFactor ? [
                // The known dev secret and recovery codes (UsersFactory::withTwoFactor).
                'two_factor_secret' => UsersFactory::TWO_FACTOR_SECRET,
                'two_factor_recovery_codes' => UsersFactory::TWO_FACTOR_RECOVERY_CODES,
                'two_factor_confirmed_at' => now(),
            ] : []));
        }

        return $users;
    }

    /** @param  array<string, UsersModel>  $users */
    private function seedOrganization(array $users): void
    {
        $types = LocationTypesModel::query()->whereNull('organization_id')->pluck('id', 'code');
        $mainRole = fn (string $key) => MainRoles::idFor($key)
            ?? throw new \RuntimeException("The {$key} main role is not seeded; run the system seed first.");
        $owner = $mainRole(RolesModel::OWNER);
        $admin = $mainRole(RolesModel::ADMIN);
        $viewer = $mainRole(RolesModel::VIEWER);

        // The root first: it becomes the organization everything else is created in.
        $root = LocationsModel::query()->create([
            'name' => 'Kilima Retail', 'code' => 'KR', 'slug' => self::ORGANIZATION, 'parent_id' => null,
            'location_type_id' => $types['ORG'],
            'status_id' => StatusesModel::ACTIVE, 'created_by_id' => UsersModel::SYSTEM,
        ]);

        CurrentOrganization::instance()->run($root, function () use ($root, $types, $users, $owner, $admin, $viewer) {
            $branch = LocationsModel::query()->create([
                'name' => 'Arusha Branch', 'code' => 'KR-01', 'parent_id' => $root->id,
                'location_type_id' => $types['BR'],
                'status_id' => StatusesModel::ACTIVE, 'created_by_id' => UsersModel::SYSTEM,
            ]);

            OrganizationSettings::putBranding(OrganizationSettings::defaultAccent());

            // The owner and the admin sit at the root; Rehema is a viewer at the branch.
            foreach ([
                [self::AMINA, $root, $owner, []],
                [self::REHEMA, $branch, $viewer, []],
                [self::OMARI, $root, $admin, []],
            ] as [$email, $location, $roleId, $customRoles]) {
                UserLocationsModel::query()->create([
                    'user_id' => $users[$email]->id,
                    'location_id' => $location->id,
                    'role_id' => $roleId,
                    'is_primary' => true,
                    'roles' => $customRoles,
                    'created_by_id' => UsersModel::SYSTEM,
                ]);
            }
        });
    }
}
