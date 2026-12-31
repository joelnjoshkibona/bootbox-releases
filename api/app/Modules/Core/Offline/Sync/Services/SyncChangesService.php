<?php

namespace App\Modules\Core\Offline\Sync\Services;

use App\Modules\Core\Offline\Sync\SyncRecord;
use App\Modules\Kernel\Places\Locations\Services\LocationContextService;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Http\SelectController;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * GET /sync/changes?since=<cursor>&modules=Tasks,Projects: what changed since the cursor, oldest first, deletions
 * included, only in the request's organization and the user's locations, only for modules they may list. The cursor
 * is opaque to the phone: a base64 JSON of each module's last (updated_at, id).
 *
 * then the modules those point at (`sync.reference`), marked readonly, narrowed to what a picker shows and scoped
 * as the website's picker is, for a user who may list a sync module that names them.
 */
class SyncChangesService
{
    public const PAGE = 200;

    public function __construct(private SyncModules $modules) {}

    public function execute(array $data): array
    {
        $valid = validator($data, ['since' => ['nullable', 'string', 'max:4000'], 'modules' => ['nullable', 'string', 'max:2000'], 'limit' => ['nullable', 'integer', 'min:1', 'max:1000']])->validate();
        $cursor = $this->decode($valid['since'] ?? null);
        $wanted = array_filter(array_map('trim', explode(',', (string) ($valid['modules'] ?? ''))));
        $limit = (int) ($valid['limit'] ?? self::PAGE);
        $user = Auth::user();

        $changes = [];
        $hasMore = false;
        foreach ($this->modules->all() as $key => $module) {
            if (($wanted && ! in_array($key, $wanted, true)) || ! Gate::allows('permission', ["{$key}.list"])) {
                continue;
            }
            $room = $limit - count($changes);
            if ($room <= 0) {
                $hasMore = true;
                break;
            }
            $rows = $this->query($module, $cursor[$key] ?? null, $user)->limit($room + 1)->get();
            if ($rows->count() > $room) {
                $hasMore = true;
                $rows = $rows->take($room);
            }
            foreach ($rows as $row) {
                $changes[] = [
                    'module' => $key,
                    'id' => (string) $row->uuid,
                    'op' => $row->deleted_at ? 'delete' : 'upsert',
                    'record' => $row->deleted_at ? null : SyncRecord::toPhone($row),
                    'version' => (int) ($row->version ?? 1),
                ];
                $cursor[$key] = [(string) $row->getRawOriginal('updated_at'), (int) $row->id]; // the database's own text, compared as stored
            }
        }

        foreach ($hasMore ? [] : $this->modules->references() as $key => $ref) {
            if ($wanted && ! in_array($key, $wanted, true)) {
                continue; // ?modules= names exactly what is wanted; the phone's own pull names none and gets all
            }
            if (! array_filter($ref['for'], fn ($for) => Gate::allows('permission', ["{$for}.list"]))) {
                continue;
            }
            $room = $limit - count($changes);
            if ($room <= 0) {
                $hasMore = true;
                break;
            }
            [$query, $columns] = $this->referenceQuery($ref['model'], $cursor[$key] ?? null, $ref['columns'] ?? []);
            $rows = $query->limit($room + 1)->get();
            if ($rows->count() > $room) {
                $hasMore = true;
                $rows = $rows->take($room);
            }
            foreach ($rows as $row) {
                $deleted = $row->getAttribute('deleted_at') !== null;
                $changes[] = [
                    'module' => $key,
                    'id' => (string) $row->uuid,
                    'op' => $deleted ? 'delete' : 'upsert',
                    'record' => $deleted ? null : array_intersect_key($row->getAttributes(), array_flip($columns)),
                    'version' => (int) ($row->version ?? 1),
                    'readonly' => true,
                ];
                $cursor[$key] = [(string) $row->getRawOriginal('updated_at'), (int) $row->id];
            }
        }

        return ['status' => true, 'code' => 200, 'message' => 'Changes', 'data' => ['changes' => $changes, 'cursor' => $this->encode($cursor), 'has_more' => $hasMore]];
    }

    private function query(array $module, ?array $after, ?UsersModel $user): Builder
    {
        /** @var class-string<Model> $model */
        $model = $module['model'];
        $query = $model::query()->withTrashed();
        $table = $query->getModel()->getTable();
        if ($after) {
            [$at, $id] = $after;
            $query->where(fn ($q) => $q->where("{$table}.updated_at", '>', $at)->orWhere(fn ($q) => $q->where("{$table}.updated_at", $at)->where("{$table}.id", '>', $id)));
        }
        if (isset($module['keep']['days'])) {
            $query->where("{$table}.updated_at", '>=', now()->subDays((int) $module['keep']['days']));
        }
        if ($user instanceof UsersModel && Schema::hasColumn($table, 'location_id')) {
            // the same rule as the module's list: a record without a location is visible when its list says so
            app(LocationContextService::class)->applyLocationFiltering($query, $user, [], $this->listIncludesNull($module));
        }

        return SyncRecord::withLines($model, $query)->orderBy("{$table}.updated_at")->orderBy("{$table}.id"); // a document with its lines
    }

    /**
     * A reference module's rows, as its website picker scopes them, and the columns a picker needs (never more).
     *
     * @param  class-string<Model>  $model
     * @return array{0: Builder, 1: list<string>}
     */
    private function referenceQuery(string $model, ?array $after, array $extra = []): array
    {
        $instance = new $model;
        $table = $instance->getTable();
        $label = SelectController::resolveLabelColumn(null, $model, $table) ?? 'name';
        $columns = array_values(array_filter(
            array_unique(['id', 'uuid', $label, 'organization_id', 'location_id', 'parent_id', 'version', ...$extra]),
            fn ($c) => is_string($c) && preg_match('/^[a-z_][a-z0-9_]*$/', $c) && Schema::hasColumn($table, $c) && ! in_array($c, $instance->getHidden(), true)
        ));
        $query = in_array(SoftDeletes::class, class_uses_recursive($model), true) ? $model::query()->withTrashed() : $model::query();
        $query = SelectController::scopeToAccessibleLocations($query, $model);
        if ($after) {
            [$at, $id] = $after;
            $query->where(fn ($q) => $q->where("{$table}.updated_at", '>', $at)->orWhere(fn ($q) => $q->where("{$table}.updated_at", $at)->where("{$table}.id", '>', $id)));
        }
        $select = array_map(fn ($c) => "{$table}.{$c}", array_unique([...$columns, 'id', 'uuid', 'updated_at']));
        if (Schema::hasColumn($table, 'deleted_at')) {
            $select[] = "{$table}.deleted_at";
        }

        return [$query->select($select)->orderBy("{$table}.updated_at")->orderBy("{$table}.id"), $columns];
    }

    private function listIncludesNull(array $module): bool
    {
        $list = preg_replace('/CreateService$/', 'ListService', $module['create']);

        return class_exists($list) && property_exists($list, 'locationScopeIncludesNull')
            && (bool) (new \ReflectionClass($list))->getStaticPropertyValue('locationScopeIncludesNull', false);
    }

    /** @return array<string, array{0: string|null, 1: int}> */
    private function decode(?string $since): array
    {
        if ($since === null || $since === '') {
            return [];
        }
        $json = json_decode((string) base64_decode($since, true), true);
        if (! is_array($json)) {
            throw ValidationException::withMessages(['since' => [__('This cursor is not one the server gave.')]]);
        }

        return $json;
    }

    private function encode(array $cursor): string
    {
        return base64_encode((string) json_encode($cursor));
    }
}
