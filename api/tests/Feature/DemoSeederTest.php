<?php

namespace Tests\Feature;

use App\Modules\Kernel\Organizations\Organizations\AccentTokens;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Organizations\Organizations\OrganizationSettings;
use App\Modules\Kernel\Users\Users\UsersModel;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The demo organization seeds cleanly: Kilima Retail with its branch, the owner, the admin and a viewer at the branch. */
class DemoSeederTest extends TestCase
{
    public function test_it_seeds_kilima_retail_with_its_users(): void
    {
        $this->seed(DemoSeeder::class);

        $organizationId = Organizations::query()->where('slug', 'kilima-retail')->value('id');
        $this->assertNotNull($organizationId);

        $locations = DB::table('locations')->where('organization_id', $organizationId)->orderBy('id')->pluck('name')->all();
        $this->assertSame(['Kilima Retail', 'Arusha Branch'], $locations);
        // the product's default accent (any preset or color new_product.py wrote) with its derived tokens
        $default = AccentTokens::normalize(OrganizationSettings::defaultAccent());
        $branding = json_decode(DB::table('settings')->where('organization_id', $organizationId)->where('key', 'branding')->value('value'), true);
        $this->assertEquals(['accent' => $default, 'accent_tokens' => AccentTokens::derive($default)], $branding);

        $amina = UsersModel::where('email', 'amina.juma@kilimaretail.example')->firstOrFail();
        $rehema = UsersModel::where('email', 'rehema.mrema@kilimaretail.example')->firstOrFail();
        $omari = UsersModel::where('email', 'omari.mwinyi@kilimaretail.example')->firstOrFail();
        $mainRole = fn (UsersModel $user) => DB::table('roles')->where('id', Organizations::mainRoleId($user, $organizationId))->value('name');
        $this->assertSame('Owner', $mainRole($amina));
        $this->assertSame('Viewer', $mainRole($rehema));
        $this->assertSame('Admin', $mainRole($omari));
        $this->assertSame(['Omari Mwinyi', '+255700011707', 'omari.m', true], [$omari->name, $omari->phone, $omari->username, $omari->hasTwoFactor()]);

        $row = fn (UsersModel $user) => DB::table('user_locations')->join('locations', 'locations.id', '=', 'user_locations.location_id')
            ->where('user_locations.user_id', $user->id)->value('locations.name');
        $this->assertSame('Kilima Retail', $row($amina));
        $this->assertSame('Kilima Retail', $row($omari));
        $this->assertSame('Arusha Branch', $row($rehema));

        // Running it twice is a no-op.
        $this->seed(DemoSeeder::class);
        $this->assertSame(2, DB::table('locations')->where('organization_id', $organizationId)->count());
    }

    public function test_the_owner_sees_the_whole_organization_and_a_viewer_cannot_manage_locations(): void
    {
        $this->seed(DemoSeeder::class);

        Sanctum::actingAs(UsersModel::where('email', 'amina.juma@kilimaretail.example')->firstOrFail());
        $this->withHeader('X-Organization', 'kilima-retail')->getJson('/api/locations/list?per_page=100')->assertOk()
            ->assertJsonCount(2, 'data.data');

        Sanctum::actingAs(UsersModel::where('email', 'rehema.mrema@kilimaretail.example')->firstOrFail());
        $this->withHeader('X-Organization', 'kilima-retail')->getJson('/api/locations/list?per_page=100')->assertForbidden();
    }
}
