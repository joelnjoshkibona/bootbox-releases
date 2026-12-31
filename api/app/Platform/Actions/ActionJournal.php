<?php

namespace App\Platform\Actions;

use App\Modules\Kernel\System\ActionRuns\ActionRunEffectsModel;
use App\Modules\Kernel\System\ActionRuns\ActionRunsModel;
use App\Platform\Support\ApplicationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * the journal of an action run. While a declared action runs, every record it creates, changes or deletes (in any
 * module) is noted with its values from before, in the action's own transaction; a reverse action replays them
 * backwards, refused when one of them was changed since. A write that bypasses the models (a mass update, DB::table, a
 * pivot sync, saveQuietly) cannot be journaled: in an action that a reverse action undoes, it fails the action with the
 * reason rather than escape the undo; in any other it is allowed (nothing will replay that run).
 */
final class ActionJournal
{
    /** @var list<array{run: ActionRunsModel, seq: int, writes: array<string, int>, effects: array<string, int>}> */
    private static array $stack = [];

    /** The database manager the write counter listens on (a new application, as in each test, gets its own). */
    private static ?int $listening = null;

    /** Tables whose writes are not records' (the journal's own, queues, closures, caches): never counted. */
    private const UNCOUNTED = [
        'action_runs', 'action_run_effects', 'jobs', 'failed_jobs', 'job_batches', 'notifications', 'location_closures',
        'cache', 'cache_locks', 'sessions', 'personal_access_tokens', 'queue_job_runs',
    ];

    /** Columns a reverse never puts back: who and when it last changed is the reverse's own. */
    private const NOT_RESTORED = ['updated_by_id', 'updated_at', 'version'];

    /** Runs `$fn` (the action's handle) as one journaled run of `$module.$key` on `$record`, inside the caller's transaction. */
    public static function record(string $module, string $key, Model $record, callable $fn, ?int $approvalRequestId = null): ActionRunsModel
    {
        self::listen();
        $run = ActionRunsModel::create([
            'uuid' => (string) Str::uuid(),
            'organization_id' => $record->getAttribute('organization_id'),
            'module' => $module,
            'action' => $key,
            'subject_type' => $record::class,
            'subject_id' => (string) $record->getKey(),
            'status_before' => self::code($record),
            'run_by_id' => Auth::id(),
            'approval_request_id' => $approvalRequestId,
        ]);
        self::$stack[] = ['run' => $run, 'seq' => 0, 'writes' => [], 'effects' => []];
        try {
            $fn();
        } finally {
            $frame = array_pop(self::$stack);
        }
        foreach (ModuleActions::isReversed($module, $key) ? $frame['writes'] : [] as $table => $n) {
            if ($n > ($frame['effects'][$table] ?? 0)) {
                throw new \LogicException("{$module}.{$key} wrote to {$table} without its models (a mass update, DB::table, a pivot sync or saveQuietly): such a write cannot be undone. Write it through its model, or undo it in the action's reverse().");
            }
        }
        $run->update(['status_after' => self::code($record->fresh() ?? $record)]);

        return $run;
    }

    public static function current(): ?ActionRunsModel
    {
        return self::$stack === [] ? null : self::$stack[array_key_last(self::$stack)]['run'];
    }

    /** A model event during a run (JournalsActions): the record, what happened, its changed values from before. */
    public static function note(Model $model, string $op, array $before): void
    {
        if (self::$stack === [] || $model instanceof ActionRunsModel || $model instanceof ActionRunEffectsModel) {
            return;
        }
        $i = array_key_last(self::$stack);
        $frame = &self::$stack[$i];
        $frame['seq']++;
        $frame['effects'][$model->getTable()] = ($frame['effects'][$model->getTable()] ?? 0) + 1;
        ActionRunEffectsModel::create([
            'run_id' => $frame['run']->id,
            'seq' => $frame['seq'],
            'model_type' => $model::class,
            'model_id' => (string) $model->getKey(),
            'op' => $op,
            'before' => $before,
            'after_version' => $model->getAttribute('version'),
        ]);
    }

    /**
     * Undoes a run: refused with the reason when a record it touched was changed since (its version, as the phone's sync
     * checks), else its effects replayed backwards — created ones removed, changed ones given their values from before,
     * deleted ones restored. Runs inside the reverse action's own journaled run.
     */
    public static function replay(ActionRunsModel $run): void
    {
        $effects = $run->effects()->get();
        // the state each record was left in: its last effect in the run
        $last = [];
        foreach ($effects as $e) {
            $last["{$e->model_type}#{$e->model_id}"] = $e;
        }
        foreach ($last as $e) {
            $model = self::find($e);
            $why = match ($e->op) {
                'deleted' => $model === null ? (self::soft($e->model_type) ? __('is gone for good') : null) : ($model->trashed() ? self::versionChanged($model, $e) : __('was brought back since')),
                default => $model === null || (self::soft($e->model_type) && $model->trashed()) ? __('was deleted since') : self::versionChanged($model, $e),
            };
            if ($why !== null) {
                throw new ApplicationException(__(':record :why: undo that first.', ['record' => self::describe($e, $model), 'why' => $why]));
            }
        }
        foreach ($effects->sortByDesc('seq') as $e) {
            $model = self::find($e);
            match ($e->op) {
                'created' => $model?->delete(),
                'updated' => $model?->forceFill(array_diff_key($e->before ?? [], array_flip(self::NOT_RESTORED)))->save(),
                'deleted' => $model !== null ? $model->restore() : (new $e->model_type)->forceFill($e->before ?? [])->save(),
                default => null,
            };
        }
    }

    private static function versionChanged(Model $model, ActionRunEffectsModel $e): ?string
    {
        if ($e->after_version === null || (int) $model->getAttribute('version') === $e->after_version) {
            return null;
        }
        // a record whose own lifecycle moves on (a delegation accepted) is undone all the same, when it says so
        if ($e->op === 'created' && method_exists($model, 'undoOverItsChanges') && $model->undoOverItsChanges()) {
            return null;
        }
        $when = $model->getAttribute('updated_at');

        return $when ? __('was changed on :date since', ['date' => Carbon::parse($when)->locale(app()->getLocale())->translatedFormat('j M')]) : __('was changed since');
    }

    /** "The approval delegation Juma" — what the user reads in a refusal. */
    private static function describe(ActionRunEffectsModel $e, ?Model $model): string
    {
        $what = Str::lower(Str::singular(Str::headline(Str::beforeLast(class_basename($e->model_type), 'Model'))));
        $name = null;
        foreach (['name', 'title', 'label', 'reference', 'description', 'number'] as $col) {
            if ($model !== null && is_string($v = $model->getAttribute($col)) && $v !== '') {
                $name = $v;
                break;
            }
        }

        return 'The '.$what.($name !== null ? " \"{$name}\"" : " #{$e->model_id}");
    }

    private static function find(ActionRunEffectsModel $e): ?Model
    {
        $class = $e->model_type;
        $query = $class::query()->withoutGlobalScopes();
        if (self::soft($class)) {
            $query->withTrashed();
        }

        return $query->find($e->model_id);
    }

    private static function soft(string $class): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive($class), true);
    }

    private static function code(Model $record): ?string
    {
        return method_exists($record, 'statusCode') ? $record->statusCode() : null;
    }

    /** Counts the run's writes per table (insert, update, delete on the default connection), to find the unjournaled. */
    private static function listen(): void
    {
        if (self::$listening === spl_object_id(app('db'))) {
            return;
        }
        self::$listening = spl_object_id(app('db'));
        DB::listen(function (QueryExecuted $q) {
            if (self::$stack === [] || $q->connectionName !== DB::getDefaultConnection()) {
                return;
            }
            if (! preg_match('/^\s*(?:insert\s+(?:or\s+\w+\s+)?into|update|delete\s+from)\s+[`"\[]?(\w+)/i', $q->sql, $m) || in_array($m[1], self::UNCOUNTED, true)) {
                return;
            }
            $i = array_key_last(self::$stack);
            self::$stack[$i]['writes'][$m[1]] = (self::$stack[$i]['writes'][$m[1]] ?? 0) + 1;
        });
    }
}
