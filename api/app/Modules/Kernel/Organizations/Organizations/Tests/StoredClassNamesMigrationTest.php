<?php

namespace App\Modules\Kernel\Organizations\Organizations\Tests;

use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** Class names stored under the old folders (Core's People, Kernel's Tenancy) are renamed, so tokens and other polymorphic rows still find their user. (glossary: allow) */
class StoredClassNamesMigrationTest extends TestCase
{
    use WorksInOrganizations;

    private function migration(): object
    {
        return require base_path('app/Modules/Kernel/Organizations/Organizations/Migrations/2026_12_07_000001_rename_stored_class_names.php');
    }

    public function test_a_token_and_any_type_column_stored_under_the_old_names_still_reach_their_user_and_down_puts_them_back(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $user = $this->makeUserIn($org, 'editor');
        $token = $user->createToken('a browser from before the rename');
        $old = 'App\\Modules\\Core\\People\\Users\\UsersModel';  // glossary: allow (a name stored before the rename)
        DB::table('personal_access_tokens')->where('id', $token->accessToken->id)->update(['tokenable_type' => $old]);
        // any table with a column ending in _type, one the migration has never heard of
        Schema::create('stored_class_names_probe', function (Blueprint $t) {
            $t->id();
            $t->string('owner_type')->nullable();
        });
        DB::table('stored_class_names_probe')->insert([['owner_type' => 'App\\Modules\\Kernel\\Tenancy\\Organizations\\Example'], ['owner_type' => 'App\\Modules\\Kernel\\Places\\Locations\\LocationsModel'], ['owner_type' => null]]);  // glossary: allow

        $this->assertNotSame(200, $this->getJson('/api/profile', ['Authorization' => 'Bearer '.$token->plainTextToken])->status(), 'under the old name the token finds no user');
        $this->app['auth']->forgetGuards();

        $migration = $this->migration();
        $migration->up();
        $migration->up(); // idempotent

        // the folder rename gives Core's Users; the move to the tiers that follows gives Kernel's
        $this->assertSame('App\\Modules\\Core\\Users\\Users\\UsersModel', DB::table('personal_access_tokens')->where('id', $token->accessToken->id)->value('tokenable_type'));
        (require base_path('app/Modules/Kernel/Organizations/Organizations/Migrations/2026_12_13_000001_move_stored_class_names_to_their_tier.php'))->up();
        $this->assertSame(UsersModel::class, DB::table('personal_access_tokens')->where('id', $token->accessToken->id)->value('tokenable_type'));
        $this->assertSame(['App\\Modules\\Kernel\\Organizations\\Organizations\\Example', 'App\\Modules\\Kernel\\Places\\Locations\\LocationsModel', null],
            DB::table('stored_class_names_probe')->orderBy('id')->pluck('owner_type')->all(), 'every *_type column; other names and nulls untouched');
        $this->getJson('/api/profile', ['Authorization' => 'Bearer '.$token->plainTextToken])->assertOk();

        (require base_path('app/Modules/Kernel/Organizations/Organizations/Migrations/2026_12_13_000001_move_stored_class_names_to_their_tier.php'))->down();
        $migration->down();
        $this->assertSame($old, DB::table('personal_access_tokens')->where('id', $token->accessToken->id)->value('tokenable_type'));
    }
}
