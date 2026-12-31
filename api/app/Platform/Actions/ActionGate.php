<?php

namespace App\Platform\Actions;

use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * The one place that holds an action back for approval. It is asked where every caller passes, never in a controller:
 * ModuleActions::run() and a row of a batch for a module's own actions, and the start of every delete service
 * (BaseService does it for {Module}DeleteService), and once a create's or an edit's values are checked, before anything is
 * saved (BaseService again, for {Module}CreateService and EditService), so the web, the phone, a child tab, a batch, an API key and a synced
 * change all meet it. Two things pass: what an operation that was let through does as part of itself (within()), and
 * the platform's own work, with nobody signed in (a schedule, a seeder).
 */
final class ActionGate
{
    private static int $inside = 0;

    /** @var list<string> the actions ({Module}.{key}) a request approved for the work being done now */
    private static array $approved = [];

    /** Whether this user's action on the record must wait for an approval. */
    public static function holds(string $module, string $key, Model $record): bool
    {
        return self::$inside === 0 && ! in_array("{$module}.{$key}", self::$approved, true) && Auth::id() !== null && app(ActionApprovals::class)->needsApproval($module, $key, $record);
    }

    /**
     * Runs an operation that may go ahead: what it does to other records is part of it and is not asked about again.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public static function within(Closure $work): mixed
    {
        self::$inside++;
        try {
            return $work();
        } finally {
            self::$inside--;
        }
    }

    /**
     * Runs what one request approved for many records: these actions go ahead, and any other still waits.
     *
     * @template T
     *
     * @param  list<string>  $actions  {Module}.{key}
     * @param  Closure(): T  $work
     * @return T
     */
    public static function approved(array $actions, Closure $work): mixed
    {
        $before = self::$approved;
        self::$approved = [...$before, ...$actions];
        try {
            return $work();
        } finally {
            self::$approved = $before;
        }
    }

    /**
     * The first line of a delete service's execute(): the 409 answer when deleting this record must wait, else null (the
     * service goes on). Anything that is not a listed module's {Module}DeleteService is null.
     */
    public static function holdsDelete(object $service, array $params, ?Builder $query = null): ?array
    {
        if (self::$inside > 0 || Auth::id() === null || ! is_string($params['uuid'] ?? null)) {
            return null;
        }
        $module = ModuleDeletes::moduleOf($service);
        if ($module === null) {
            return null;
        }
        $model = ModuleActions::model($module);
        // one out of the user's reach, or not the parent's (a child tab), is the service's to answer: not found
        $query = $query ?? $params['query'] ?? null;
        $record = ($query instanceof Builder ? clone $query : $model::applyRecordScope($model::query()))->where('uuid', $params['uuid'])->first();

        return $record !== null && self::holds($module, ModuleDeletes::KEY, $record) ? self::refusal() : null;
    }

    /**
     * Asked by a create or edit service once its values passed their rules, so only what could be saved can be asked for:
     * the 409 answer when saving must wait (or the 202 of the request it became), else null and the service goes on.
     * $check refuses what the save itself would (a locked record, totals that changed): it throws. A service that saves
     * for a module under another name (a role's permissions) says $as [module, create|edit].
     *
     * @param  array<string, mixed>  $valid  the validated values
     * @param  array<string, mixed>  $params  the route's: the uuid, the values it sets
     * @param  Model|Closure|null  $record  the record an edit is about, when the service has it (or how to find it)
     * @param  array<string, mixed>|Closure  $rules  the rules the values passed
     * @param  array{0: string, 1: string}|null  $as
     */
    public static function holdsSave(object $service, array $valid, array $params = [], Model|Closure|null $record = null, array|Closure $rules = [], ?Closure $check = null, ?array $as = null): ?array
    {
        [$module, $key] = self::$inside > 0 || Auth::id() === null ? [null, null] : ($as ?? ModuleSaves::of($service) ?? [null, null]);
        if ($module === null) {
            return null;
        }
        $model = ModuleActions::model($module);
        $params = array_filter($params, 'is_scalar');
        $valid = array_diff_key($valid, ['uuid' => 1, 'query' => 1]);
        if ($key === ModuleSaves::EDIT) {
            $record = value($record) ?? $model::applyRecordScope($model::query())->where('uuid', $params['uuid'] ?? '')->first();
            if ($record === null) {
                return null; // not found: the service says so
            }
        } else {
            $record = (new $model)->forceFill(array_filter($valid + $params, 'is_scalar'));
        }
        if (! self::holds($module, $key, $record)) {
            return null;
        }
        if ($check !== null) {
            $check($record);
        }
        self::refuseWhatIsNeverKept($valid);
        // with what the route sets on the record (the parent of a child tab)
        $changes = SaveChanges::of($module, $record, $valid + array_diff_key(array_intersect_key($params, $record->getAttributes()), ['uuid' => 1]), value($rules));
        if ($changes === [] && $key === ModuleSaves::EDIT) {
            return null; // every value really is the record's own (SaveChanges): nothing to ask for
        }

        return app(ActionApprovals::class)->save(new PendingSave($module, $key, $record, $service::class, $valid, $params, $changes));
    }

    /** A request keeps the values until it is decided, for its approvers to read: never a secret, and it cannot keep a file. */
    private static function refuseWhatIsNeverKept(array $valid): void
    {
        array_walk_recursive($valid, function ($value, $key) {
            if ($value !== null && $value !== '' && preg_match('/password|passcode|secret|token|^pin$/i', (string) $key)) {
                throw new ApplicationException(__('This needs approval, and it holds a secret that a request never keeps. Ask the Owner to do it.'));
            }
            if (is_object($value)) {
                throw new ApplicationException(__('This needs approval, and a request cannot keep the file sent with it. Ask the Owner to do it.'));
            }
        });
    }

    /** The answer of an action that waits: 409, `data.approval` true. */
    public static function refusal(): array
    {
        return Helpers::error(ApprovalNeeded::MESSAGE, 409, ['approval' => true]);
    }
}
