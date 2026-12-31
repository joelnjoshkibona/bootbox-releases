<?php

namespace App\Platform\Actions;

use App\Modules\Kernel\System\ActionRuns\ActionRunsModel;
use App\Modules\Kernel\System\WorkflowStatuses\WorkflowStatuses;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * the actions the enabled modules declare in their module.json ("actions": { "close": { … } }), and what the
 * platform does with them: their permissions, their service, the record they run on and their approval gate.
 */
final class ModuleActions
{
    /** @return array<string, array> the module's action entries, by key */
    public static function of(string $module): array
    {
        return ModuleRegistry::enabled()[$module]['manifest']['actions'] ?? [];
    }

    public static function entry(string $module, string $key): array
    {
        return self::of($module)[$key] ?? throw new \LogicException("{$module} has no action '{$key}'");
    }

    /** @return class-string<Model> */
    public static function model(string $module): string
    {
        return ModuleRegistry::enabled()[$module]['namespace']."\\{$module}Model";
    }

    public static function service(string $module, string $key): ModuleAction
    {
        $class = ModuleRegistry::enabled()[$module]['namespace']."\\Services\\{$module}".Str::studly($key).'Service';
        if (! class_exists($class) || ! is_subclass_of($class, ModuleAction::class)) {
            throw new \LogicException("{$module}.{$key}: {$class} must exist and extend ".ModuleAction::class);
        }

        return app($class);
    }

    /** [module, action key] of a service class: App\…\Tasks\Services\TasksCloseService → ['Tasks', 'close'] */
    public static function keyOf(string $class): array
    {
        $parts = explode('\\', $class);
        $module = $parts[count($parts) - 3];

        return [$module, lcfirst(Str::between(end($parts), $module, 'Service'))];
    }

    /** The record, within the signed-in user's reach (404 otherwise). */
    public static function find(string $module, string $uuid): Model
    {
        $model = self::model($module);

        return $model::applyRecordScope($model::query())->where('uuid', $uuid)->firstOrFail();
    }

    /**
     * Why the action does not apply to the record in its status, or null. An entry's "from"
     * lists the workflow statuses it applies from; without it, every status.
     */
    public static function refusal(string $module, string $key, Model $record): ?string
    {
        $entry = self::entry($module, $key);
        $from = $entry['from'] ?? null;
        // a reverse applies from the status the action it reverses leads to, unless it says otherwise
        if ($from === null && isset($entry['reverses'])) {
            $status = self::of($module)[$entry['reverses']]['status'] ?? null;
            $from = $status !== null ? [$status] : null;
        }
        if (! is_array($from) || $from === [] || ! method_exists($record, 'statusCode')) {
            return null;
        }
        $code = $record->statusCode();
        if (in_array($code, $from, true)) {
            return null;
        }
        $labels = defined($record::class.'::WORKFLOW')
            ? app(WorkflowStatuses::class)->rows($record::WORKFLOW)->pluck('label', 'code')->all()
            : [];
        $word = fn (?string $c) => $c === null ? __('without a status') : ($labels[$c] ?? $c);
        $label = (string) (self::entry($module, $key)['label'] ?? $key);

        $words = array_map($word, $from);
        $last = array_pop($words);

        return __(':action is for one that is :statuses: this one is :status.', ['action' => $label, 'statuses' => $words === [] ? $last : implode(', ', $words).' '.__('or').' '.$last, 'status' => $word($code)]);
    }

    /**
     * Runs the action on the record now: validated, in a transaction; refused outside the statuses it applies from, and
     * with ApprovalNeeded while its approval is on.
     */
    public static function run(string $module, string $key, Model $record, array $input): Model
    {
        if (ActionGate::holds($module, $key, $record)) {
            throw new ApprovalNeeded;
        }
        if (($why = self::refusal($module, $key, $record)) !== null) {
            throw new ApplicationException($why);
        }
        $service = self::service($module, $key);
        $data = $service->validate($input);
        self::stamp($record);
        // journaled, so a reverse action can undo all it did
        ActionGate::within(fn () => DB::transaction(fn () => ActionJournal::record($module, $key, $record, fn () => $service->handle($record, $data))));

        return $record->fresh();
    }

    /**
     * a reverse action ("reverses": "approve") undoes the last run of the action it reverses on the record: every
     * record that run created, changed or deleted, in any module, and the record's status. Refused with the reason when
     * there is nothing to undo, or when something it touched was changed since. The forward action's service may undo
     * what the journal cannot see in its reverse(). Runs inside the reverse's own journaled run.
     */
    public static function isReversed(string $module, string $key): bool
    {
        try {
            foreach (self::of($module) as $entry) {
                if (($entry['reverses'] ?? null) === $key) {
                    return true;
                }
            }
        } catch (\Throwable) {
            // a module with no declared actions: nothing reverses it
        }

        return false;
    }

    public static function undo(string $module, string $key, Model $record): void
    {
        $target = (string) (self::entry($module, $key)['reverses'] ?? throw new \LogicException("{$module}.{$key} reverses no action"));
        $run = ActionRunsModel::query()
            ->where('subject_type', $record::class)->where('subject_id', (string) $record->getKey())
            ->where('module', $module)->where('action', $target)->whereNull('reversed_by_run_id')
            ->latest('id')->first();
        if ($run === null) {
            $label = (string) (self::entry($module, $target)['label'] ?? $target);
            throw new ApplicationException(__('There is nothing to undo: :action was not done on this one.', ['action' => $label]));
        }
        ActionJournal::replay($run);
        $forward = self::service($module, $target);
        if (method_exists($forward, 'reverse')) {
            $forward->reverse($record, $run);
        }
        $run->update(['reversed_by_run_id' => ActionJournal::current()?->id]);
    }

    /**
     * An action changes the record, so who ran it is its "updated by" (the Timeline's): set
     * before the action's own save, which stores it with the change.
     */
    public static function stamp(Model $record): void
    {
        if (Auth::id() !== null && array_key_exists('updated_by_id', $record->getAttributes())) {
            $record->forceFill(['updated_by_id' => Auth::id()]);
        }
    }

    /** Seeds a permission per action ({Module}.{action}); Helpers::saveModuleCRUDPermissions calls it. */
    public static function seedPermissions(string $module): void
    {
        foreach (self::of($module) as $key => $entry) {
            Helpers::savePermission([
                'name' => "{$module}.{$key}",
                'title' => ($entry['label'] ?? Str::headline($key))." ({$module})",
                'description' => "Allows user to run the {$key} action on {$module}",
                'module' => $module,
                'created_by_id' => UsersModel::SYSTEM,
            ]);
        }
    }

    /** @return list<string> the module's bulk actions */
    public static function bulk(string $module): array
    {
        return array_keys(array_filter(self::of($module), fn (array $e) => ! empty($e['bulk'])));
    }
}
