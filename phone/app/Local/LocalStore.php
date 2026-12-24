<?php

namespace App\Local;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * the phone's one store for every module's records (local_records, the record as JSON), answering the same
 * list contract as the API: filters[field] = {operator, value} with the API's 14 operators, filters[search] over
 * the record's text, params sort / order / page / per_page, and { data, meta }. A module with app/Local/Modules/{Key}.php
 * gets its rules applied (LocalModule) or every call handed to it (LocalModuleStore).
 */
class LocalStore
{
    public const OPERATORS = ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'in', 'nin', 'contains', 'begins', 'ends', 'between', 'null', 'not_null'];

    public function list(string $module, array $filters = [], array $params = []): array
    {
        if ($own = $this->ownStore($module)) {
            return $own->list($filters, $params);
        }
        $query = $this->rows($module);
        foreach ($filters as $field => $criteria) {
            if (! is_array($criteria) || ! isset($criteria['operator'])) {
                continue;
            }
            $this->filter($query, (string) $field, (string) $criteria['operator'], $criteria['value'] ?? null);
        }
        $perPage = max(1, min((int) ($params['per_page'] ?? 20), 100));
        $page = max(1, (int) ($params['page'] ?? 1));
        $total = (clone $query)->count();
        $sort = (string) ($params['sort'] ?? 'updated_at');
        $order = strtolower((string) ($params['order'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $query->orderByRaw('json_extract(data, ?) '.$order, [$this->path($sort)])->orderBy('id', $order);
        $rows = $query->forPage($page, $perPage)->pluck('data')->map(fn ($d) => json_decode($d, true))->all();

        return ['data' => $rows, 'meta' => ['current_page' => $page, 'last_page' => max(1, (int) ceil($total / $perPage)), 'per_page' => $perPage, 'total' => $total]];
    }

    public function view(string $module, string $id): ?array
    {
        if ($own = $this->ownStore($module)) {
            return $own->view($id);
        }
        $data = $this->rows($module)->where('id', $id)->value('data');

        return $data === null ? null : json_decode($data, true);
    }

    /**
     * Keeps a new record (no $id: it gets a ULID made here) or changes one. In on-the-phone mode the version counts up
     * here; in sync mode it stays the server's, which the queued change is based on.
     *
     * @return array{record: array, op: string, version: int|null}
     */
    public function save(string $module, array $input, ?string $id = null, bool $countVersion = true): array
    {
        $own = $this->ownStore($module);
        // a module with its own store keeps nothing in local_records: an id there means an edit
        $existing = $id && ! $own ? DB::table('local_records')->where('module', $module)->where('id', $id)->whereNull('deleted_at')->first() : null;
        $op = ($own ? $id !== null : (bool) $existing) ? 'edit' : 'create';
        $input = array_diff_key($input, array_flip(['id', 'uuid', 'version', 'created_at', 'updated_at', 'deleted_at']));
        $hook = $this->hook($module);
        if ($hook) {
            $input = validator($input, $hook->rules($op))->validate();
        }
        if ($own) {
            $record = $own->save($input, $id);

            return ['record' => $record, 'op' => $op, 'version' => $record['version'] ?? null];
        }

        $id = $existing ? $id : ($id ?: strtolower((string) Str::ulid()));
        $now = now()->toIso8601ZuluString('microsecond');
        $record = array_merge($existing ? json_decode($existing->data, true) : ['created_at' => $now], $input, ['uuid' => $id, 'updated_at' => $now]);
        $version = $existing?->version;
        if ($countVersion) {
            $version = ($version ?? 0) + 1;
            $record['version'] = $version;
        }
        if ($hook) {
            $record = $hook->saving($record, $op);
        }
        DB::table('local_records')->updateOrInsert(['module' => $module, 'id' => $id], ['data' => json_encode($record), 'version' => $version, 'updated_at' => now(), 'deleted_at' => null]);

        return ['record' => $record, 'op' => $op, 'version' => $version];
    }

    /**
     * an action's declared changes (the status it moves to, the fields it sets) laid over a record kept here, with
     * no form rules (the action's own service decides on the server). Answers the record and the version it was at.
     *
     * @return array{record: array, version: int|null}
     */
    public function patch(string $module, string $id, array $changes, bool $countVersion = true): array
    {
        if ($own = $this->ownStore($module)) {
            $record = $own->view($id);
            abort_if($record === null, 404, 'Not found on this phone.');
            $version = isset($record['version']) ? (int) $record['version'] : null;
            $changes = array_diff_key($changes, array_flip(['id', 'uuid', 'version', 'created_at', 'updated_at', 'deleted_at']));
            $record = array_merge($record, $changes, ['updated_at' => now()->toIso8601ZuluString('microsecond')]);
            if ($countVersion) {
                $record['version'] = ($version ?? 0) + 1;
            }
            $own->put($id, $record);

            return ['record' => $record, 'version' => $version];
        }
        $row = DB::table('local_records')->where('module', $module)->where('id', $id)->whereNull('deleted_at')->first();
        abort_if(! $row, 404, 'Not found on this phone.');
        $changes = array_diff_key($changes, array_flip(['id', 'uuid', 'version', 'created_at', 'updated_at', 'deleted_at']));
        $record = array_merge(json_decode($row->data, true), $changes, ['updated_at' => now()->toIso8601ZuluString('microsecond')]);
        $version = $row->version;
        if ($countVersion) {
            $record['version'] = $version = ($version ?? 0) + 1;
        }
        DB::table('local_records')->where('module', $module)->where('id', $id)->update(['data' => json_encode($record), 'version' => $version, 'updated_at' => now()]);

        return ['record' => $record, 'version' => $row->version];
    }

    /** @return int|null the version the record had (what a queued delete is based on); null when there was nothing */
    public function delete(string $module, string $id): ?int
    {
        if ($own = $this->ownStore($module)) {
            $own->delete($id);

            return null;
        }
        $row = DB::table('local_records')->where('module', $module)->where('id', $id)->whereNull('deleted_at')->first();
        if (! $row) {
            return null;
        }
        DB::table('local_records')->where('module', $module)->where('id', $id)->update(['deleted_at' => now()]);

        return $row->version;
    }

    /** Records kept here, per module (the Sync page's "Kept on this phone"): a module's own store counts its own. */
    public function counts(): array
    {
        $own = $this->ownStores();
        $counts = DB::table('local_records')->whereNull('deleted_at')->whereNotIn('module', array_keys($own))->groupBy('module')->selectRaw('module, count(*) as records')->get()
            ->mapWithKeys(fn ($r) => [$r->module => (int) $r->records])->all();
        foreach ($own as $module => $store) {
            $total = (int) ($store->list([], ['per_page' => 1])['meta']['total'] ?? 0);
            if ($total > 0) {
                $counts[$module] = $total;
            }
        }
        ksort($counts);

        return array_map(fn ($module, $records) => ['module' => $module, 'records' => $records], array_keys($counts), array_values($counts));
    }

    /**
     * Every module that keeps its own store, by key: the classes in app/Local/Modules and any other loaded there.
     *
     * @return array<string, LocalModuleStore>
     */
    public function ownStores(): array
    {
        foreach (glob(app_path('Local/Modules/*.php')) ?: [] as $file) {
            class_exists('App\\Local\\Modules\\'.basename($file, '.php'));
        }
        $stores = [];
        foreach (get_declared_classes() as $class) {
            if (str_starts_with($class, 'App\\Local\\Modules\\') && is_subclass_of($class, LocalModuleStore::class)) {
                $stores[substr($class, strlen('App\\Local\\Modules\\'))] = app($class);
            }
        }
        ksort($stores);

        return $stores;
    }

    private function rows(string $module): Builder
    {
        return DB::table('local_records')->where('module', $module)->whereNull('deleted_at');
    }

    private function filter(Builder $query, string $field, string $operator, mixed $value): void
    {
        if (! in_array($operator, self::OPERATORS, true)) {
            throw ValidationException::withMessages(["filters.{$field}" => ["The operator {$operator} is not one of the list contract's."]]);
        }
        if ($field === 'search') {
            $term = trim((string) $value);
            if ($term !== '') {
                // the record's values, not its field names
                $query->whereRaw("exists (select 1 from json_each(local_records.data) where json_each.type = 'text' and json_each.value like ?)", ['%'.$this->like($term).'%']);
            }

            return;
        }
        $path = $this->path($field);
        $col = 'json_extract(data, ?)';
        if ($this->onDays($query, $path, $col, $operator, $value)) {
            return;
        }
        $one = fn ($v) => is_numeric($v) && ! is_string($v) ? $v : (is_string($v) && preg_match('/^-?\d+(\.\d+)?$/', $v) ? $v + 0 : $v);
        $list = fn ($v) => array_map($one, is_array($v) ? array_values($v) : explode(',', (string) $v));
        match ($operator) {
            'eq' => $query->whereRaw("{$col} = ?", [$path, $one($value)]),
            'neq' => $query->whereRaw("({$col} is null or {$col} != ?)", [$path, $path, $one($value)]),
            'gt' => $query->whereRaw("{$col} > ?", [$path, $one($value)]),
            'gte' => $query->whereRaw("{$col} >= ?", [$path, $one($value)]),
            'lt' => $query->whereRaw("{$col} < ?", [$path, $one($value)]),
            'lte' => $query->whereRaw("{$col} <= ?", [$path, $one($value)]),
            'in' => $query->whereRaw("{$col} in (".implode(',', array_fill(0, max(1, count($list($value))), '?')).')', [$path, ...($list($value) ?: [null])]),
            'nin' => $query->whereRaw("({$col} is null or {$col} not in (".implode(',', array_fill(0, max(1, count($list($value))), '?')).'))', [$path, $path, ...($list($value) ?: [null])]),
            'contains' => $query->whereRaw("{$col} like ? escape '\\'", [$path, '%'.$this->like((string) $value).'%']),
            'begins' => $query->whereRaw("{$col} like ? escape '\\'", [$path, $this->like((string) $value).'%']),
            'ends' => $query->whereRaw("{$col} like ? escape '\\'", [$path, '%'.$this->like((string) $value)]),
            'between' => $query->whereRaw("{$col} between ? and ?", [$path, ...array_slice(array_pad($list($value), 2, null), 0, 2)]),
            'null' => $query->whereRaw("({$col} is null or {$col} = '')", [$path, $path]),
            'not_null' => $query->whereRaw("({$col} is not null and {$col} != '')", [$path, $path]),
        };
    }

    /**
     * A bare date (2026-08-05) is the whole day, as on the server: "after" the 5th starts on the 6th, "on or before" it
     * keeps its evening. The day is the app's own (its time zone); a value stored as a time (UTC, 2026-08-05T19:30:00Z)
     * is compared with that day's bounds, a value stored as a date with the date. False when the filter is not one.
     */
    private function onDays(Builder $query, string $path, string $col, string $operator, mixed $value): bool
    {
        $bare = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1;
        $days = $operator === 'between' ? array_slice(array_values((array) $value), 0, 2) : [$value];
        if (! in_array($operator, ['eq', 'neq', 'gt', 'gte', 'lt', 'lte', 'between'], true) || count($days) !== ($operator === 'between' ? 2 : 1) || ! collect($days)->every($bare)) {
            return false;
        }
        // a day's first second and the next day's, in UTC as the phone stores times: a stored time is in the day when start <= it < next
        $bounds = function (string $day): array {
            $start = CarbonImmutable::parse($day, config('app.timezone'))->startOfDay();

            return [$start->utc()->format('Y-m-d\TH:i:s'), $start->addDay()->utc()->format('Y-m-d\TH:i:s')];
        };
        [$from, $to] = [$days[0], $days[count($days) - 1]];
        [$start] = $bounds($from);
        [, $next] = $bounds($to);
        $isDate = "length({$col}) = 10";
        // [the condition on a stored date, its bindings, the condition on a stored time, its bindings]
        [$onDate, $dateArgs, $onTime, $timeArgs] = match ($operator) {
            'eq', 'neq', 'between' => ["{$col} between ? and ?", [$path, $from, $to], "{$col} >= ? and {$col} < ?", [$path, $start, $path, $next]],
            'gt' => ["{$col} > ?", [$path, $from], "{$col} >= ?", [$path, $next]],
            'gte' => ["{$col} >= ?", [$path, $from], "{$col} >= ?", [$path, $start]],
            'lt' => ["{$col} < ?", [$path, $from], "{$col} < ?", [$path, $start]],
            'lte' => ["{$col} <= ?", [$path, $from], "{$col} < ?", [$path, $next]],
        };
        $in = "(({$isDate} and {$onDate}) or (length({$col}) > 10 and {$onTime}))";
        $args = [$path, ...$dateArgs, $path, ...$timeArgs];
        $operator === 'neq'
            ? $query->whereRaw("({$col} is null or not {$in})", [$path, ...$args])
            : $query->whereRaw($in, $args);

        return true;
    }

    private function path(string $field): string
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z0-9_]+)*$/', $field)) {
            throw ValidationException::withMessages(['filters' => ["{$field} is not a field name."]]);
        }

        return '$.'.$field;
    }

    private function like(string $term): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
    }

    private function hook(string $module): ?LocalModule
    {
        $class = $this->moduleClass($module);

        return $class && is_subclass_of($class, LocalModule::class) ? app($class) : null;
    }

    /** The module's own store (app/Local/Modules/{Key}.php implements LocalModuleStore), or null for the generic one. */
    public function ownStore(string $module): ?LocalModuleStore
    {
        $class = $this->moduleClass($module);

        return $class && is_subclass_of($class, LocalModuleStore::class) ? app($class) : null;
    }

    private function moduleClass(string $module): ?string
    {
        $class = 'App\\Local\\Modules\\'.Str::studly($module);

        return preg_match('/^[A-Za-z][A-Za-z0-9]*$/', $module) && class_exists($class) ? $class : null;
    }
}
