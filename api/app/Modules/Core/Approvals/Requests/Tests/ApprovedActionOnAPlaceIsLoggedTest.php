<?php

namespace App\Modules\Core\Approvals\Requests\Tests;

use App\Modules\Core\Approvals\Requests\Engine\ModuleActionApproval;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\Requests\Tests\PlaceProbes\PlaceProbesModel;
use App\Modules\Kernel\System\ActionRuns\ActionRunsModel;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Platform\Actions\ModuleActions;
use App\Platform\Modules\ModuleRegistry;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * A module's action on a record keyed by a uuid (here a user's place in a location) runs once approved, is logged
 * with the record and every record it changed, and its reverse puts them back. The action log holds a number or a
 * uuid, whichever key the record has: MySQL refused a uuid in a number column, and a uuid read back as a number found
 * no record to undo.
 */
class ApprovedActionOnAPlaceIsLoggedTest extends TestCase
{
    use WorksInOrganizations;

    protected function setUp(): void
    {
        parent::setUp();
        ModuleRegistry::flush();
        $all = ModuleRegistry::all();
        $all['PlaceProbes'] = [
            'key' => 'PlaceProbes', 'tier' => 'Custom', 'group' => 'Work', 'enabled' => true, 'description' => 'Places, for the approval tests',
            'namespace' => __NAMESPACE__.'\\PlaceProbes', 'path' => 'PlaceProbes', 'dir' => __DIR__.'/PlaceProbes', 'type' => 'module',
            'manifest' => ['key' => 'PlaceProbes', 'actions' => [
                'makePrimary' => ['label' => 'Make main place', 'approval' => true],
                'putBack' => ['label' => 'Put back', 'reverses' => 'makePrimary'],
            ]],
        ];
        (new \ReflectionProperty(ModuleRegistry::class, 'all'))->setValue(null, $all);
    }

    protected function tearDown(): void
    {
        ModuleRegistry::flush();
        parent::tearDown();
    }

    public function test_an_approved_action_on_a_users_place_is_logged_and_its_reverse_puts_it_back(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $rehema = $this->makeUserIn($org, 'viewer', userAttributes: ['name' => 'Rehema Mrema']);
        $main = UserLocationsModel::withoutGlobalScopes()->where('user_id', $rehema->id)->where('location_id', $org->id)->firstOrFail();
        $branch = UserLocationsModel::factory()->create(['user_id' => $rehema->id, 'location_id' => $this->makeBranch($org, 'Arusha Branch')->id, 'role_id' => $main->role_id, 'is_primary' => false]);
        $place = PlaceProbesModel::withoutGlobalScopes()->findOrFail($branch->getKey());
        $request = RequestsModel::factory()->create(['subject_type' => PlaceProbesModel::class, 'subject_id' => $place->getKey(), 'subject_meta' => ['data' => []]]);

        (new ModuleActionApproval('PlaceProbes', 'makePrimary'))->onRequestApproved($request, $place);

        $this->assertSame([false, true], [(bool) $main->fresh()->is_primary, (bool) $branch->fresh()->is_primary]);
        $run = ActionRunsModel::query()->where('action', 'makePrimary')->sole();
        $this->assertSame([PlaceProbesModel::class, $place->getKey(), $request->id], [$run->subject_type, $run->subject_id, $run->approval_request_id]);
        $this->assertSame(collect([$main->getKey(), $branch->getKey()])->sort()->values()->all(), $run->effects()->pluck('model_id')->sort()->values()->all(), 'every place it changed, by its key');

        ModuleActions::run('PlaceProbes', 'putBack', $place->fresh(), []);

        $this->assertSame([true, false], [(bool) $main->fresh()->is_primary, (bool) $branch->fresh()->is_primary]);
        $this->assertNotNull($run->fresh()->reversed_by_run_id);
    }
}
