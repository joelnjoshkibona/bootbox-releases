<?php

namespace App\Modules\Custom\Work\Tasks\Tests;

use App\Modules\Core\Approvals\RequestTypes\Services\RequestTypesCatalog;
use App\Modules\Custom\Work\Tasks\TasksModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\System\WorkflowStatuses\WorkflowStatuses;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/** the task actions' contract (permission, reach, fields, approval, nothing to undo). Generated: rewritten every run. */
class TasksActionsContractTest extends TestCase
{
    use WorksInOrganizations;

    private function as($user, $org): array
    {
        $this->app['auth']->forgetGuards();
        $this->app->forgetScopedInstances();

        return $this->asUserIn($user, $org);
    }

    private function fields($org): array
    {
        return [
            'description' => 'Hello',
            'due_date' => '2030-01-15',
        ];
    }

    private function record($org, array $as): string
    {
        return $this->postJson('/api/tasks/create', ['name' => 'Contract task', 'location_id' => $org->id] + $this->fields($org), $as)->assertCreated()->json('data.uuid');
    }

    public function test_every_action_needs_its_permission_and_a_record_in_reach(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $uuid = $this->record($org, $this->as($this->makeUserIn($org, 'owner'), $org));
        $viewer = $this->as($this->makeUserIn($org, 'viewer', [$this->makeCustomRole($org, 'Readers', ['Tasks.list', 'Tasks.view'])]), $org);
        $other = $this->makeOrganization('Pwani Agro');
        $stranger = $this->as($this->makeUserIn($other, 'owner'), $other);
        foreach (['close', 'reopen', 'reassign'] as $action) {
            $this->postJson("/api/tasks/{$uuid}/{$action}", [], $viewer)->assertForbidden();
            $this->postJson("/api/tasks/{$uuid}/{$action}", [], $stranger)->assertNotFound();
        }
    }

    public function test_an_actions_fields_are_validated(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeUserIn($org, 'owner'), $org);
        $uuid = $this->record($org, $as);
        foreach (['reassign' => ['assignee_id']] as $action => $fields) {
            $this->postJson("/api/tasks/{$uuid}/{$action}", [], $as)->assertStatus(422)->assertJsonValidationErrors($fields);
        }
    }

    public function test_an_approval_action_waits_for_approval_while_its_workflow_applies(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $uuid = $this->record($org, $this->as($this->makeUserIn($org, 'owner'), $org));
        CurrentOrganization::instance()->run($org, fn () => RequestTypesCatalog::ensure()); // a workflow per approval action
        $admin = $this->as($this->makeUserIn($org, 'admin'), $org);
        foreach (['close'] as $action) {
            $this->postJson("/api/tasks/{$uuid}/{$action}", [], $admin)->assertStatus(409)->assertJsonPath('data.approval', true);
        }
    }

    public function test_a_reverse_action_with_nothing_to_undo_is_refused(): void
    {
        $org = $this->makeOrganization('Kilima Retail');
        $as = $this->as($this->makeUserIn($org, 'owner'), $org);
        $uuid = $this->record($org, $as);
        foreach (['reopen' => 'done'] as $action => $status) {
            TasksModel::withoutEvents(fn () => TasksModel::query()->withoutGlobalScopes()->where('uuid', $uuid)->firstOrFail()
                ->forceFill([TasksModel::statusColumn() => app(WorkflowStatuses::class)->id('task', $status)])->save());
            $this->postJson("/api/tasks/{$uuid}/{$action}", [], $as)->assertStatus(422)
                ->assertJsonPath('message', fn (string $m) => str_starts_with($m, 'There is nothing to undo'));
        }
    }
}
