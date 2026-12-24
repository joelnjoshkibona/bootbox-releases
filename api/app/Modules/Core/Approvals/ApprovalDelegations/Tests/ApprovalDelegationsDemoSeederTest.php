<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations\Tests;

use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Modules\ModuleDemoSeeders;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The demo organization's delegations come from this module's own demo seeder. */
class ApprovalDelegationsDemoSeederTest extends TestCase
{
    public function test_it_seeds_the_owners_delegations(): void
    {
        $this->seed([DemoSeeder::class, ModuleDemoSeeders::class]);
        $organizationId = Organizations::query()->where('slug', 'kilima-retail')->value('id');
        $amina = UsersModel::where('email', 'amina.juma@kilimaretail.example')->firstOrFail();
        $omari = UsersModel::where('email', 'omari.mwinyi@kilimaretail.example')->firstOrFail();

        $delegations = DB::table('approval_delegations')->where('organization_id', $organizationId)->orderBy('id')->get();
        $this->assertSame(['Trip to Arusha', 'Family wedding in Moshi'], $delegations->pluck('reason')->all());
        $this->assertSame([$amina->id, $amina->id], $delegations->pluck('delegator_user_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([$omari->id, $omari->id], $delegations->pluck('delegate_user_id')->map(fn ($id) => (int) $id)->all());

        Sanctum::actingAs($amina);
        $list = $this->withHeader('X-Organization', 'kilima-retail')->getJson('/api/approval-delegations/list')->assertOk()->json('data.data');
        $this->assertSame(['active', 'expired'], array_column($list, 'state'));
    }
}
