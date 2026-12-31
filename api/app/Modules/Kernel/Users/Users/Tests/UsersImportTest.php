<?php

namespace App\Modules\Kernel\Users\Users\Tests;

use App\Modules\Kernel\Access\Roles\Seeders\MainRoles;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\OffersThePlatformsRoles;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * Users import a file as Add user invites: a new row is invited (its name, both contacts, its main role at its
 * location, the invitation); an existing user found by email is updated in name and phone only, never in role; an
 * owner is never made by a file; a row with no way to sign in is wrong. From a location's Users tab, every row
 * works there.
 */
class UsersImportTest extends TestCase
{
    use OffersThePlatformsRoles;
    use WorksInOrganizations;

    private LocationsModel $org;

    private LocationsModel $arusha;

    private UsersModel $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->org = $this->makeOrganization('Kilima Retail');
        $this->arusha = $this->makeBranch($this->org, 'Arusha Branch');
        $this->arusha->update(['code' => 'ARU']);
        $this->owner = $this->makeUserIn($this->org, 'owner', [], null, ['name' => 'Amina Juma']);
    }

    private function import(string $csv, array $plan, ?UsersModel $as = null): array
    {
        $headers = $this->asUserIn($as ?? $this->owner, $this->org);
        $read = $this->withHeaders($headers)->post('/api/imports/Users/read', ['file' => UploadedFile::fake()->createWithContent('staff.csv', $csv)])->assertOk()->json('data');
        $this->app['auth']->forgetGuards();
        $run = $this->withHeaders($headers)->postJson('/api/imports/Users/start', ['token' => $read['token'], 'mapping' => $read['mapping']] + $plan)->assertStatus(202)->json('data');
        $this->app['auth']->forgetGuards();

        return $this->withHeaders($headers)->getJson("/api/reports/runs/{$run['uuid']}")->assertOk()->json('data');
    }

    public function test_a_file_invites_new_users_and_updates_existing_users_in_name_and_phone_only(): void
    {
        $this->needsModule('Imports');
        $this->needsModule('UserInvitations');
        $omari = $this->makeUserIn($this->org, 'viewer', [], null, ['name' => 'Omari', 'email' => 'omari@kilima.test']);
        $csv = "Name,Email,Phone,Main role,Location\n"
            ."Zawadi Mollel,Zawadi@Kilima.test,+255 700 023 551,Editor,ARU\n"
            ."Omari Said,omari@kilima.test,+255 700 024 688,Admin,Arusha Branch\n"
            ."Hamisi Swai,hamisi@kilima.test,,Owner,ARU\n"
            ."Juma Kweka,,,Viewer,ARU\n";

        $run = $this->import($csv, ['exists' => 'update', 'wrong' => 'skip']);
        $this->assertSame('completed', $run['status'], (string) $run['error_message']);
        $this->assertSame([1, 1, 2], [$run['result']['done'], $run['result']['updated'], $run['result']['wrong']]);

        $zawadi = UsersModel::query()->where('email', 'zawadi@kilima.test')->firstOrFail();
        $this->assertSame(['Zawadi Mollel', '+255700023551'], [$zawadi->name, $zawadi->phone]);
        $row = UserLocationsModel::withoutGlobalScopes()->where('user_id', $zawadi->id)->firstOrFail();
        $this->assertSame([$this->arusha->id, MainRoles::idFor('editor')], [$row->location_id, $row->role_id]);
        $this->assertDatabaseHas('user_invitations', ['user_id' => $zawadi->id]);

        $omari->refresh();
        $this->assertSame(['Omari Said', '+255700024688'], [$omari->name, $omari->phone]);
        $this->assertSame(MainRoles::idFor('viewer'), UserLocationsModel::withoutGlobalScopes()->where('user_id', $omari->id)->value('role_id')); // never a role

        $why = collect($run['result']['skipped'])->pluck('reason', 'label');
        $this->assertStringContainsString('"Owner" does not exist', (string) $why['Row 4']);
        $this->assertSame('An email or a phone is needed to sign in.', $why['Row 5']);
        $this->assertDatabaseMissing('users', ['email' => 'hamisi@kilima.test']);
    }

    public function test_from_a_locations_users_tab_every_row_works_there_and_only_who_may_import_does(): void
    {
        $this->needsModule('Imports');
        $run = $this->import("Name,Email,Main role\nRehema Mrema,rehema@kilima.test,Viewer\n", ['context' => ['lock' => ['location_id' => $this->arusha->uuid]], 'wrong' => 'nothing']);
        $this->assertSame('completed', $run['status'], (string) $run['error_message']);
        $rehema = UsersModel::query()->where('email', 'rehema@kilima.test')->firstOrFail();
        $this->assertSame($this->arusha->id, UserLocationsModel::withoutGlobalScopes()->where('user_id', $rehema->id)->value('location_id'));

        $editor = $this->makeUserIn($this->org, 'editor');
        $this->withHeaders($this->asUserIn($editor, $this->org))->get('/api/imports/Users/template')->assertForbidden();
    }

    public function test_a_phone_typed_as_people_type_it_finds_the_user_it_belongs_to(): void
    {
        $this->needsModule('Imports');
        $omari = $this->makeUserIn($this->org, 'viewer', [], null, ['name' => 'Omari', 'phone' => '+255700024688']);

        $run = $this->import("Name,Phone,Main role,Location\nOmari Said,0700 024 688,Admin,ARU\n", ['exists' => 'update', 'wrong' => 'skip']);

        $this->assertSame([0, 1, 0], [$run['result']['done'], $run['result']['updated'], $run['result']['wrong']]);
        $this->assertSame('Omari Said', $omari->refresh()->name);
    }
}
