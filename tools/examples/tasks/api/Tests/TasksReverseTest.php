<?php

namespace App\Modules\Custom\Work\Tasks\Tests;

use App\Modules\Custom\Work\TaskNotes\TaskNotesModel;
use App\Modules\Custom\Work\Tasks\TasksModel;
use App\Modules\Kernel\System\ActionRuns\ActionRunsModel;
use App\Modules\Kernel\System\WorkflowStatuses\WorkflowStatuses;
use App\Platform\Actions\ActionJournal;
use App\Platform\Actions\ModuleActions;
use App\Platform\Support\ApplicationException;
use Illuminate\Support\Facades\DB;
use Tests\Support\WorksInOrganizations;
use Tests\TestCase;

/**
 * a reverse action undoes everything the action it reverses did: the record's status, and records it created or
 * changed in other modules; refused when there is nothing to undo or something it touched was changed since; a write
 * the journal cannot see fails the action; a failed action leaves no journal. Hand-written for the example.
 */
class TasksReverseTest extends TestCase
{
    use WorksInOrganizations;

    private function start(): array
    {
        $org = $this->makeOrganization('Kilima Retail');
        $owner = $this->makeUserIn($org, 'owner');
        $as = $this->asUserIn($owner, $org);
        $uuid = $this->postJson('/api/tasks/create', ['name' => 'Inspect the roof', 'location_id' => $org->id], $as)->assertCreated()->json('data.uuid');

        return [$as, $uuid, fn () => TasksModel::query()->withoutGlobalScopes()->where('uuid', $uuid)->first()];
    }

    public function test_reopen_puts_back_the_status_close_changed(): void
    {
        [$as, $uuid, $task] = $this->start();
        $this->putJson("/api/tasks/{$uuid}/edit", ['task_status_id' => app(WorkflowStatuses::class)->id('task', 'doing')], $as)->assertOk();

        $this->postJson("/api/tasks/{$uuid}/close", [], $as)->assertOk();
        $this->assertSame('done', $task()->statusCode());

        $this->postJson("/api/tasks/{$uuid}/reopen", [], $as)->assertOk();
        $this->assertSame('doing', $task()->statusCode()); // the status it had, not the first one
        $run = ActionRunsModel::query()->where('action', 'close')->first();
        $this->assertNotNull($run->reversed_by_run_id);
        $this->assertSame('reopen', ActionRunsModel::query()->find($run->reversed_by_run_id)->action);

        // the close it undid is spent: closing again and reopening again works, once each
        $this->postJson("/api/tasks/{$uuid}/close", [], $as)->assertOk();
        $this->postJson("/api/tasks/{$uuid}/reopen", [], $as)->assertOk();
        $this->assertSame('doing', $task()->statusCode());
    }

    public function test_reopen_applies_only_to_a_done_task_and_needs_a_close_to_undo(): void
    {
        [$as, $uuid, $task] = $this->start();
        $this->postJson("/api/tasks/{$uuid}/reopen", [], $as)->assertStatus(422)->assertJsonPath('message', 'Reopen is for one that is Done: this one is Open.');

        // Done without a Close (set before closing was an action): nothing to undo
        TasksModel::withoutEvents(fn () => $task()->forceFill(['task_status_id' => app(WorkflowStatuses::class)->id('task', 'done')])->save());
        $this->postJson("/api/tasks/{$uuid}/reopen", [], $as)->assertStatus(422)->assertJsonPath('message', 'There is nothing to undo: Close was not done on this one.');
    }

    public function test_what_an_action_created_in_another_module_is_removed_and_a_change_since_refuses(): void
    {
        [$as, $uuid, $task] = $this->start();
        $record = $task();

        // a run that also writes in another module (as an approval opening a delegation would)
        DB::transaction(fn () => ActionJournal::record('Tasks', 'close', $record, function () use ($record) {
            TaskNotesModel::query()->create(['task_id' => $record->id, 'title' => 'Closed: shelves counted', 'organization_id' => $record->organization_id]);
            $record->update([$record::statusColumn() => app(WorkflowStatuses::class)->id('task', 'done')]);
        }));
        $note = TaskNotesModel::query()->withoutGlobalScopes()->where('task_id', $record->id)->first();
        $this->assertNotNull($note);

        // changed since: refused, naming it; nothing undone
        $note->update(['title' => 'Closed: shelves counted twice']);
        try {
            DB::transaction(fn () => ActionJournal::record('Tasks', 'reopen', $task(), fn () => ModuleActions::undo('Tasks', 'reopen', $task())));
            $this->fail('the reverse ran over a change');
        } catch (ApplicationException $e) {
            $this->assertStringStartsWith('The task note "Closed: shelves counted twice" was changed', $e->getMessage());
            $this->assertStringEndsWith('since: undo that first.', $e->getMessage());
        }
        $this->assertSame('done', $task()->statusCode());
        $this->assertNull(TaskNotesModel::query()->withoutGlobalScopes()->find($note->id)?->deleted_at);

        // put back as the run left it: the reverse removes the note and reopens the task
        $note->update(['title' => 'Closed: shelves counted']);
        TaskNotesModel::query()->withoutGlobalScopes()->whereKey($note->id)->update(['version' => 1]); // as it was after the run
        DB::transaction(fn () => ActionJournal::record('Tasks', 'reopen', $task(), fn () => ModuleActions::undo('Tasks', 'reopen', $task())));
        $this->assertSame('open', $task()->statusCode());
        $this->assertNotNull(TaskNotesModel::query()->withoutGlobalScopes()->withTrashed()->find($note->id)->deleted_at);
    }

    public function test_a_write_the_journal_cannot_see_fails_the_action_and_a_failed_action_leaves_no_journal(): void
    {
        [$as, $uuid, $task] = $this->start();
        $record = $task();
        $runs = ActionRunsModel::query()->count();

        try {
            DB::transaction(fn () => ActionJournal::record('Tasks', 'close', $record, fn () => DB::table('tasks')->where('id', $record->id)->update(['name' => 'Renamed in bulk'])));
            $this->fail('a blind write went through');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('wrote to tasks without its models', $e->getMessage());
        }
        $this->assertSame('Inspect the roof', $task()->name); // rolled back with the action
        $this->assertSame($runs, ActionRunsModel::query()->count()); // and no journal of it
    }

    public function test_an_action_nothing_reverses_may_write_around_its_models(): void
    {
        [$as, $uuid, $task] = $this->start();
        $record = $task();
        // reassign has no reverse: its run is journaled, but a write the journal cannot see is allowed
        DB::transaction(fn () => ActionJournal::record('Tasks', 'reassign', $record, fn () => DB::table('tasks')->where('id', $record->id)->update(['name' => 'Renamed in bulk'])));
        $this->assertSame('Renamed in bulk', $task()->name);
    }
}
