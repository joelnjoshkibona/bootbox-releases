<?php

namespace App\Modules\Kernel\System\Trash\Services;

use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Traits\BelongsToOrganization;
use App\Modules\Kernel\System\Logs\ActivityLogsModel;
use App\Modules\Kernel\System\Trash\TrashKeptModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Modules\ModuleRegistry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * what the caller may see in the trash, across every module whose model soft-deletes or whose records are kept aside
 * (read through TrashKeptModel, one class for all of them: its queries are narrowed to the module here).
 *
 * A module's deleted records are visible to someone who may list that module ({Module}.list) and only within the
 * current organization; rows shared by every organization (organization_id NULL) and modules that are not
 * organization-scoped are the developer account's alone. "Deleted by" and "deleted with it" come from the activity
 * log: every delete in one request shares its request id, so the records deleted with one are the other deletes of
 * that request that are still in the trash.
 */
class TrashRecordsService
{
    /** Days a record stays in the trash before trash:purge deletes it for good. */
    public const KEEP_DAYS = 30;

    /** Days left under which the list warns. */
    public const WARN_DAYS = 7;

    /** The column that names a record, the first one the table has. */
    private const LABEL_COLUMNS = ['name', 'title', 'original_name', 'number', 'code', 'username', 'email', 'key', 'label'];

    /** The most deleted records read per module for one list. */
    private const PER_MODULE = 1000;

    public function isDeveloper(): bool
    {
        return (string) Auth::id() === (string) UsersModel::DEVELOPER;
    }

    /** @return array<string, class-string<Model>> module key => model class, for the modules the caller may see */
    public function modules(): array
    {
        $out = [];
        foreach (TrashModuleResolver::getModules() as $module) {
            $class = TrashModuleResolver::resolve($module['key']);
            if ($class && $this->maySee($module['key'], $class)) {
                $out[$module['key']] = $class;
            }
        }

        return $out;
    }

    /** The model class of a module the caller may see in the trash, or null. */
    public function resolve(string $module): ?array
    {
        $key = Str::studly(str_replace('-', '_', $module));
        $class = TrashModuleResolver::resolve($key);

        return $class && $this->maySee($key, $class) ? [$key, $class] : null;
    }

    public function maySee(string $key, string $class): bool
    {
        if ($this->isDeveloper()) {
            return true;
        }
        if (! in_array(BelongsToOrganization::class, class_uses_recursive(TrashModuleResolver::own($key) ?? $class), true)) {
            return false;
        }

        return Gate::allows('permission', ["{$key}.list"]);
    }

    /** The deleted records of a module the caller may see. */
    public function query(string $class, ?string $key = null): Builder
    {
        $query = $class::onlyTrashed();
        if ($class === TrashKeptModel::class) {
            $query->where('module', $key ?? throw new \LogicException('Records kept aside are asked for by module'));
        }
        if ($this->isDeveloper()) {
            return $query;
        }
        $org = CurrentOrganization::instance()->id();
        $column = (new $class)->qualifyColumn('organization_id');

        return $org === null ? $query->whereRaw('1 = 0') : $query->where($column, $org);
    }

    public function find(string $class, string $uuid, ?string $key = null): ?Model
    {
        return $this->query($class, $key)->where('uuid', $uuid)->first();
    }

    /** The name a record's deletes carry in the activity log: its own model's. */
    private function logName(Model|string $of, ?string $key = null): string
    {
        if ($of instanceof TrashKeptModel) {
            return $of->model;
        }

        return class_basename($of === TrashKeptModel::class ? (string) TrashModuleResolver::own((string) $key) : $of);
    }

    public function label(Model $record): string
    {
        foreach (self::LABEL_COLUMNS as $column) {
            $value = $record->getAttribute($column);
            if (is_scalar($value) && trim((string) $value) !== '') {
                return (string) $value;
            }
        }

        return Str::headline(class_basename($record)).' '.Str::limit((string) $record->getAttribute('uuid'), 8, '');
    }

    /**
     * The days a module's records stay in the trash: 30, or what its module.json says (`"trash": { "keep_days": 90 }`);
     * null (`"keep_days": null`) keeps them until someone deletes them for good, one by one.
     */
    public function keepDays(string $module): ?int
    {
        $declared = ModuleRegistry::enabled()[$module]['manifest']['trash'] ?? [];
        if (! is_array($declared) || ! array_key_exists('keep_days', $declared)) {
            return self::KEEP_DAYS;
        }
        $days = $declared['keep_days'];
        if ($days !== null && (! is_int($days) || $days < 1)) {
            throw new \LogicException("{$module}'s module.json: trash.keep_days is a number of days (1 or more) or null, not ".json_encode($days));
        }

        return $days;
    }

    /** The days left before the record goes for good; null for one that is kept until deleted. */
    public function daysLeft(Model $record, ?string $module = null): ?int
    {
        $keep = $module === null ? self::KEEP_DAYS : $this->keepDays($module);
        $deleted = $record->getAttribute('deleted_at');
        if ($keep === null || ! $deleted) {
            return $keep;
        }

        return max(0, $keep - (int) floor($deleted->diffInSeconds(now(), true) / 86400));
    }

    /**
     * Every deleted record the caller may see, newest first, as list rows.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(): array
    {
        $modules = $this->modules();
        $records = [];
        foreach ($modules as $key => $class) {
            foreach ($this->query($class, $key)->orderByDesc('deleted_at')->limit(self::PER_MODULE)->get() as $record) {
                $records[] = [$key, $record];
            }
        }

        $deletes = $this->deleteLogs($records);
        $inTrash = [];
        foreach ($records as [$key, $record]) {
            $inTrash[$key.'|'.$record->uuid] = true;
        }
        $companions = $this->companionLogs($deletes);
        $classToKey = [];
        foreach ($modules as $k => $class) {
            $classToKey[$this->logName($class, $k)] = $k;
        }
        $names = DB::table('users')->whereIn('id', collect($deletes)->pluck('user_id')->filter()->unique()->all())->pluck('name', 'id');

        $rows = [];
        foreach ($records as [$key, $record]) {
            $log = $deletes[$key.'|'.$record->uuid] ?? null;
            $with = [];
            foreach ($log ? ($companions[$log['request_id']] ?? []) : [] as [$basename, $uuid]) {
                $otherKey = $classToKey[$basename] ?? null;
                if ($otherKey === null || ($otherKey === $key && $uuid === $record->uuid) || ! isset($inTrash[$otherKey.'|'.$uuid])) {
                    continue;
                }
                $with[$otherKey] = ($with[$otherKey] ?? 0) + 1;
            }
            $days = $this->daysLeft($record, $key);
            $rows[] = [
                'module' => $key,
                'module_label' => Str::headline($key),
                'uuid' => $record->uuid,
                'label' => $this->label($record),
                'deleted_at' => $record->deleted_at?->toIso8601String(),
                'days_left' => $days,
                'warn' => $days !== null && $days < self::WARN_DAYS,
                'deleted_by' => $log && $log['user_id'] ? ['id' => (int) $log['user_id'], 'name' => $names[$log['user_id']] ?? null] : null,
                'with' => collect($with)->map(fn ($n, $k) => ['module' => $k, 'module_label' => Str::headline($k), 'count' => $n])->values()->all(),
            ];
        }

        return $rows;
    }

    /**
     * The other records deleted in the same request as this one that the caller may see and that are still in the
     * trash (what Restore puts back with it).
     *
     * @return list<array{0: string, 1: Model}> [module key, record]
     */
    public function companions(string $key, Model $record): array
    {
        $deletes = $this->deleteLogs([[$key, $record]]);
        $log = $deletes[$key.'|'.$record->uuid] ?? null;
        if (! $log) {
            return [];
        }
        $byBasename = [];
        foreach ($this->modules() as $k => $class) {
            $byBasename[$this->logName($class, $k)] = [$k, $class];
        }
        $out = [];
        foreach ($this->companionLogs($deletes)[$log['request_id']] ?? [] as [$basename, $uuid]) {
            [$otherKey, $class] = $byBasename[$basename] ?? [null, null];
            if ($otherKey === null || ($otherKey === $key && $uuid === $record->uuid)) {
                continue;
            }
            if ($other = $this->find($class, $uuid, $otherKey)) {
                $out[] = [$otherKey, $other];
            }
        }

        return $out;
    }

    /**
     * The latest delete log of each record.
     *
     * @param  list<array{0: string, 1: Model}>  $records
     * @return array<string, array{request_id: string, user_id: ?int}> keyed "module|uuid"
     */
    private function deleteLogs(array $records): array
    {
        $out = [];
        foreach (collect($records)->groupBy(fn ($r) => $r[0]) as $key => $group) {
            $basename = $this->logName($group->first()[1]);
            foreach ($group->chunk(500) as $chunk) {
                $uuids = $chunk->map(fn ($r) => (string) $r[1]->uuid)->values()->all();
                $logs = ActivityLogsModel::query()->where('action', 'delete')->where('module', $basename)
                    ->whereIn('old_data->uuid', $uuids)->orderBy('id')->get(['request_id', 'user_id', 'old_data']);
                foreach ($logs as $log) {
                    $uuid = json_decode((string) $log->old_data, true)['uuid'] ?? null;
                    if ($uuid !== null) {
                        $out[$key.'|'.$uuid] = ['request_id' => (string) $log->request_id, 'user_id' => $log->user_id ? (int) $log->user_id : null];
                    }
                }
            }
        }

        return $out;
    }

    /**
     * Every delete of the given logs' requests.
     *
     * @return array<string, list<array{0: string, 1: string}>> request id => [[model basename, uuid]]
     */
    private function companionLogs(array $deletes): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique(array_column($deletes, 'request_id'))), 500) as $ids) {
            $logs = ActivityLogsModel::query()->where('action', 'delete')->whereIn('request_id', $ids)->get(['request_id', 'module', 'old_data']);
            foreach ($logs as $log) {
                $uuid = json_decode((string) $log->old_data, true)['uuid'] ?? null;
                if ($uuid !== null) {
                    $out[(string) $log->request_id][] = [(string) $log->module, (string) $uuid];
                }
            }
        }

        return $out;
    }
}
