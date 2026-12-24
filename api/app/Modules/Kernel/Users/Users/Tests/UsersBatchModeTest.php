<?php

namespace App\Modules\Kernel\Users\Users\Tests;

use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\Services\UsersListService;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\BulkRuns;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * Batch mode through the Users list's "reinvite" bulk action: ticked rows are done at once with what was skipped
 * and why; All that match is sent as the filter and runs in the background over exactly the rows the list
 * matches; a user outside the organization is never touched.
 */
class UsersBatchModeTest extends TestCase
{
    use WorksInOrganizations;

    private LocationsModel $org;

    private LocationsModel $other;

    private UsersModel $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->org = $this->makeOrganization('Org A');
        $this->other = $this->makeOrganization('Org B');
        $this->owner = $this->makeMember($this->org, 'owner', [], null, ['name' => 'Olive Owner']);
    }

    private function pending(LocationsModel $org, string $name, string $role = 'viewer'): UsersModel
    {
        $user = $this->makeMember($org, $role, [], null, ['name' => $name]);
        $user->forceFill(['status_id' => StatusesModel::PENDING, 'password_set_at' => null])->save();

        return $user;
    }

    private function bulk(array $body, ?UsersModel $as = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders($this->asMember($as ?? $this->owner, $this->org))->postJson('/api/users/bulk-action', $body);
    }

    public function test_ticked_rows_are_done_at_once_and_the_skipped_ones_say_why(): void
    {
        $this->needsModule('UserInvitations'); // the batch resends invitations
        $pending = $this->pending($this->org, 'Paula Pending');
        $joined = $this->makeMember($this->org, 'editor', [], null, ['name' => 'Jonas Joined']);

        $this->bulk(['action' => 'reinvite', 'mode' => 'ids', 'ids' => [$pending->uuid, $joined->uuid]])
            ->assertOk()
            ->assertJsonPath('data.done', 1)
            ->assertJsonPath('data.skipped.0.uuid', $joined->uuid)
            ->assertJsonPath('data.skipped.0.label', 'Jonas Joined')
            ->assertJsonPath('data.skipped.0.reason', 'already joined');

        $this->assertDatabaseHas('user_invitations', ['user_id' => $pending->id]);
        $this->assertSame(StatusesModel::ACTIVE, (string) $joined->fresh()->status_id);
    }

    public function test_a_user_outside_the_organization_is_never_touched(): void
    {
        $this->needsModule('UserInvitations'); // the batch resends invitations
        $outsider = $this->pending($this->other, 'Otto Outsider');

        $this->bulk(['action' => 'reinvite', 'mode' => 'ids', 'ids' => [$outsider->uuid]])->assertStatus(422);
        $this->assertDatabaseMissing('user_invitations', ['user_id' => $outsider->id]);
    }

    public function test_the_action_needs_its_own_permission(): void
    {
        $this->needsModule('UserInvitations'); // the batch resends invitations
        $editor = $this->makeMember($this->org, 'editor', [], null, ['name' => 'Edna Editor']);
        $pending = $this->pending($this->org, 'Paula Pending');

        $this->bulk(['action' => 'reinvite', 'mode' => 'ids', 'ids' => [$pending->uuid]], $editor)->assertForbidden();
    }

    public function test_more_than_a_hundred_ticked_rows_run_in_the_background(): void
    {
        $this->needsModule('UserInvitations'); // the batch resends invitations
        $this->needsModule('Reports');
        $this->needsModule('UserInvitations');
        Queue::fake();
        $ids = [$this->pending($this->org, 'Paula Pending')->uuid];

        // The limit is the list's; a smaller fake set keeps the test quick.
        $service = new class extends UsersListService
        {
            public const BULK_NOW_LIMIT = 0;
        };
        $this->app->instance(UsersListService::class, $service);

        $this->bulk(['action' => 'reinvite', 'mode' => 'ids', 'ids' => $ids])->assertStatus(202)->assertJsonPath('data.type', 'bulk');
    }

    public function test_without_background_runs_the_rows_are_done_at_once(): void
    {
        $this->needsModule('UserInvitations'); // the batch resends invitations
        $this->app->offsetUnset(BulkRuns::class);
        $a = $this->pending($this->org, 'Anna Pending', 'admin');

        $this->bulk(['action' => 'reinvite', 'mode' => 'filter', 'filters' => ['search' => ['operator' => 'contains', 'value' => 'Anna']]])
            ->assertOk()->assertJsonPath('data.done', 1)->assertJsonPath('data.mode', 'filter');
        $this->assertDatabaseHas('user_invitations', ['user_id' => $a->id]);
    }
}
