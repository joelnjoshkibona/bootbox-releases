<?php

namespace App\Platform\Http\Tests;

use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Http\SelectController;
use App\Platform\Support\ApplicationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * SelectController's `?label=` param. A picker into a module whose identifying column is not
 * `name` (an order's `order_no`, a `code`) used to 500 unless someone hand-wrote a
 * format{Module}() override, even though the generator had already worked out the right display
 * column and handed it to the picker as its option-label. The picker now sends that column and
 * the controller uses it -- after checking it is a real, non-hidden column, because the value is
 * client-supplied.
 *
 * UserLocations is the fixture: no `name` column and no format override (the same model the
 * "fails loudly" test in RuntimeGotchaFixesTest uses).
 */
class SelectControllerLabelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(UsersModel::find(UsersModel::DEVELOPER));
    }

    public function test_a_real_label_column_makes_a_module_with_no_name_column_selectable(): void
    {
        $rows = $this->getJson('/api/select/UserLocations?per_page=10&label=user_id')->assertStatus(200)->json('data.data');
        $this->assertNotEmpty($rows);
        foreach ($rows as $row) { // each option reads as the column asked for
            $this->assertSame((string) $row['user_id'], (string) $row['label']);
        }
    }

    public function test_a_search_runs_against_the_label_column(): void
    {
        $user = UsersModel::factory()->create(['id' => 4242]); // a value long enough to search for (two characters at least)
        UserLocationsModel::create(['user_id' => $user->id, 'location_id' => 1, 'role_id' => 1, 'created_by_id' => UsersModel::DEVELOPER]);
        $found = $this->getJson('/api/select/UserLocations?per_page=10&label=user_id&search=4242')->assertStatus(200)->json('data.data');
        $this->assertSame(['4242'], array_map(fn ($r) => (string) $r['label'], $found)); // its own value finds it, and only it
        $this->assertSame([], $this->getJson('/api/select/UserLocations?per_page=10&label=user_id&search=zz')->assertStatus(200)->json('data.data')); // a value no row has finds none
    }

    public function test_without_a_label_the_module_still_fails_loudly(): void
    {
        $response = $this->getJson('/api/select/UserLocations?per_page=10');

        $response->assertStatus(400);
        $this->assertStringContainsString("no 'name' column", $response->json('message'));
        $this->assertStringContainsString('?label=', $response->json('message'));
    }

    public function test_a_label_that_is_not_a_column_is_not_used(): void
    {
        $this->getJson('/api/select/UserLocations?per_page=10&label=not_a_column')->assertStatus(400);
    }

    public function test_a_label_that_is_not_a_bare_identifier_never_reaches_a_query(): void
    {
        $this->getJson('/api/select/UserLocations?per_page=10&label='.urlencode('id`) or 1=1 --'))->assertStatus(400);
        $this->getJson('/api/select/UserLocations?per_page=10&label[]=user_id')->assertStatus(400);
    }

    public function test_a_hidden_column_is_never_a_valid_label(): void
    {
        // Users hides `password`: a picker asking to display it is refused, and Users falls
        // back to its own `name` column instead of ever selecting it as the label.
        $response = $this->getJson('/api/select/Users?per_page=5&label=password&search=de');

        $response->assertStatus(200);
        foreach ($response->json('data.data') as $row) {
            $this->assertArrayNotHasKey('password', $row);
        }
    }

    public function test_a_model_can_name_its_own_label_column(): void
    {
        Schema::create('probe_things', function (Blueprint $table) {
            $table->id();
            $table->string('title');
        });
        DB::table('probe_things')->insert([['title' => 'Count the shelves'], ['title' => 'Paint the door']]);

        // SELECT_LABEL on the model: no ?label=, no format method, and the search matches the title
        $found = SelectController::searchQuery(LabeledProbe::class, 'Probes', null, 'shelves')->get();
        $this->assertSame(['Count the shelves'], $found->pluck('title')->all());

        // without it the model still fails loudly, as before
        $this->expectException(ApplicationException::class);
        SelectController::searchQuery(UnlabeledProbe::class, 'Probes', null, 'x');
    }

    public function test_a_column_the_modules_list_never_shows_can_not_be_searched_as_a_label(): void
    {
        // a picker must not answer "who was given Users.delete?": the list neither shows nor filters by it
        $this->getJson('/api/select/UserLocations?label=granted_permissions&search=Users.delete')->assertStatus(400);
    }
}

class LabeledProbe extends Model
{
    public const SELECT_LABEL = 'title';

    protected $table = 'probe_things';
}

class UnlabeledProbe extends Model
{
    protected $table = 'probe_things';
}
