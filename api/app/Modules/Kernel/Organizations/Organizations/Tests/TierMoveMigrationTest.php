<?php

namespace App\Modules\Kernel\Organizations\Organizations\Tests;

use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** Class names stored before modules moved to their tier are renamed, both ways: a token still reaches its user. */
class TierMoveMigrationTest extends TestCase
{
    use WorksInOrganizations;

    public function test_names_stored_under_a_moved_module_reach_their_class_and_down_puts_them_back(): void
    {
        $migration = require base_path('app/Modules/Kernel/Organizations/Organizations/Migrations/2026_12_13_000001_move_stored_class_names_to_their_tier.php');
        $user = $this->makeUserIn($this->makeOrganization('Kilima Retail'), 'editor');
        $token = $user->createToken('a browser from before the move');
        $before = 'App\\Modules\\Core\\Users\\Users\\UsersModel';
        DB::table('personal_access_tokens')->where('id', $token->accessToken->id)->update(['tokenable_type' => $before]);
        Schema::create('tier_move_probe', function (Blueprint $t) {
            $t->id();
            $t->string('owner_type')->nullable();
        });
        DB::table('tier_move_probe')->insert([
            ['owner_type' => 'App\\Modules\\Kernel\\Access\\ApiKeys\\ApiKeysModel'],
            ['owner_type' => 'App\\Modules\\Core\\Users\\UserInvitations\\UserInvitationsModel'], // stayed in Core
            ['owner_type' => null],
        ]);

        $migration->up();
        $migration->up(); // idempotent

        $this->assertSame(UsersModel::class, DB::table('personal_access_tokens')->where('id', $token->accessToken->id)->value('tokenable_type'));
        $this->assertSame(['App\\Modules\\Core\\Access\\ApiKeys\\ApiKeysModel', 'App\\Modules\\Core\\Users\\UserInvitations\\UserInvitationsModel', null],
            DB::table('tier_move_probe')->orderBy('id')->pluck('owner_type')->all());
        $this->getJson('/api/profile', ['Authorization' => 'Bearer '.$token->plainTextToken])->assertOk();

        $migration->down();
        $this->assertSame($before, DB::table('personal_access_tokens')->where('id', $token->accessToken->id)->value('tokenable_type'));
    }
}
