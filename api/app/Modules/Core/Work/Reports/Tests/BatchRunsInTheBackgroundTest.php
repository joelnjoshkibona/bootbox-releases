<?php

namespace App\Modules\Core\Work\Reports\Tests;

use App\Modules\Core\Work\Reports\Jobs\GenerateReportJob;
use App\Modules\Core\Work\Reports\ReportsModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * A list's All that match runs in the background as a run of this module (BulkRuns), over exactly the rows the list
 * matches, as the user who asked; the Users list's "reinvite" is the example.
 */
class BatchRunsInTheBackgroundTest extends TestCase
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
        $this->owner = $this->makeUserIn($this->org, 'owner', [], null, ['name' => 'Olive Owner']);
    }

    private function pending(LocationsModel $org, string $name, string $role = 'viewer'): UsersModel
    {
        $user = $this->makeUserIn($org, $role, [], null, ['name' => $name]);
        $user->forceFill(['status_id' => StatusesModel::PENDING, 'password_set_at' => null])->save();

        return $user;
    }

    private function bulk(array $body, ?UsersModel $as = null)
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders($this->asUserIn($as ?? $this->owner, $this->org))->postJson('/api/users/bulk-action', $body);
    }

    public function test_all_that_match_is_sent_as_the_filter_and_runs_in_the_background(): void
    {
        $this->needsModule('UserInvitations');
        Queue::fake();
        $a = $this->pending($this->org, 'Anna Pending', 'admin');
        $b = $this->pending($this->org, 'Ben Pending', 'viewer');
        $this->pending($this->other, 'Otto Outsider', 'admin');

        $response = $this->bulk([
            'action' => 'reinvite',
            'mode' => 'filter',
            'label' => 'Resend the invitation',
            'filters' => ['main_role' => ['operator' => 'in', 'value' => ['admin']]],
        ])->assertStatus(202)
            ->assertJsonPath('data.type', 'bulk')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.title', 'Resend the invitation: 1 row');
        $this->assertArrayNotHasKey('ids', $response->json('data.params'));

        $run = ReportsModel::where('uuid', $response->json('data.uuid'))->firstOrFail();
        $this->assertSame([$a->uuid], $run->params['ids']);
        Queue::assertPushed(GenerateReportJob::class);

        // The job does the rows as the user who asked, inside their organization.
        (new GenerateReportJob($run->id))->execute();
        $run->refresh();
        $this->assertSame('completed', $run->status);
        $this->assertSameIgnoringKeyOrder(['done' => 1, 'skipped' => [], 'skipped_count' => 0, 'rows' => 1], $run->result);
        $this->assertDatabaseHas('user_invitations', ['user_id' => $a->id]);
        $this->assertDatabaseMissing('user_invitations', ['user_id' => $b->id]);

        $this->app['auth']->forgetGuards();
        $this->withHeaders($this->asUserIn($this->owner, $this->org))->getJson('/api/reports/runs/'.$run->uuid)
            ->assertOk()->assertJsonPath('data.result.done', 1)->assertJsonPath('data.type', 'bulk');
    }
}
