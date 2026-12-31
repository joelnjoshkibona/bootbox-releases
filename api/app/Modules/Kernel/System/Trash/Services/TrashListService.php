<?php

namespace App\Modules\Kernel\System\Trash\Services;

use App\Platform\Support\Helpers;
use Illuminate\Support\Str;

/**
 * the Trash page's list, every module at once (GET /trash/list), or one module (GET /trash/{module}/list).
 * The list contract of the other lists: filters module and deleted_by (in, nin, eq), deleted_at (a date: eq, gt, gte,
 * lt, lte, between), search (contains: record, module, who),
 * params page, per_page, sort (deleted_at, days_left, label, module) and order.
 */
class TrashListService
{
    public function __construct(private TrashRecordsService $records) {}

    public function execute(array $data, ?string $module = null): array
    {
        $rows = collect($this->records->rows());
        $canEmpty = $rows->whereNotNull('days_left')->count(); // what Empty trash would take
        $keptUntilDeleted = $rows->count() - $canEmpty;
        $modules = $rows->groupBy('module')->map(fn ($g, $k) => ['value' => $k, 'label' => $g->first()['module_label'], 'count' => $g->count()])->values();

        if ($module !== null) {
            $resolved = $this->records->resolve($module);
            if (! $resolved) {
                return Helpers::error(__('messages.not_found', ['resource' => $module]), 404);
            }
            $rows = $rows->where('module', $resolved[0]);
        }

        $deleters = $rows->pluck('deleted_by')->filter()->unique('id')->sortBy('name')->values();
        $rows = $rows->filter(fn ($r) => $this->matches($r, (array) ($data['filters'] ?? [])));
        $search = trim((string) ($data['filters']['search']['value'] ?? $data['filters']['name']['value'] ?? ''));
        if ($search !== '') {
            $needle = Str::lower($search);
            $rows = $rows->filter(fn ($r) => str_contains(Str::lower($r['label'].' '.$r['module_label'].' '.($r['deleted_by']['name'] ?? '')), $needle));
        }

        $sort = $data['params']['sort'] ?? 'deleted_at';
        $desc = ($data['params']['order'] ?? 'desc') === 'desc';
        $rows = match ($sort) {
            'days_left' => $rows->sortBy(fn ($r) => $r['days_left'] ?? PHP_INT_MAX, SORT_REGULAR, $desc), // kept until deleted: last of the soonest
            'label', 'module_label' => $rows->sortBy(fn ($r) => Str::lower($r[$sort]), SORT_NATURAL, $desc),
            default => $rows->sortBy('deleted_at', SORT_REGULAR, $desc),
        };

        $perPage = min(max(1, (int) ($data['params']['per_page'] ?? 25)), 100);
        $total = $rows->count();
        $last = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) ($data['params']['page'] ?? 1)), $last);
        $items = $rows->values()->slice(($page - 1) * $perPage, $perPage)->values();

        return Helpers::success([
            'data' => $items->all(),
            'meta' => [
                'current_page' => $page,
                'last_page' => $last,
                'per_page' => $perPage,
                'total' => $total,
                'from' => $total ? ($page - 1) * $perPage + 1 : null,
                'to' => $total ? ($page - 1) * $perPage + $items->count() : null,
            ],
            'modules' => $modules->all(),
            'keep_days' => TrashRecordsService::KEEP_DAYS,
            'can_empty' => $canEmpty,
            'kept_until_deleted' => $keptUntilDeleted,
            'filterFields' => [
                ['key' => 'module', 'label' => 'Module', 'type' => 'select', 'options' => $modules->map(fn ($m) => ['value' => $m['value'], 'label' => $m['label']])->all()],
                ['key' => 'deleted_by', 'label' => 'Deleted by', 'type' => 'select', 'options' => $deleters->map(fn ($p) => ['value' => $p['id'], 'label' => $p['name'] ?? '#'.$p['id']])->all()],
                ['key' => 'deleted_at', 'label' => 'Deleted on', 'type' => 'date'],
            ],
        ], __('messages.list_retrieved', ['resource' => 'Trashed records']));
    }

    /** Whether a row passes the module, deleted_by and deleted_at filters (search is applied apart). */
    private function matches(array $row, array $filters): bool
    {
        $values = [
            'module' => $row['module'],
            'deleted_by' => $row['deleted_by']['id'] ?? null,
            'deleted_at' => substr((string) $row['deleted_at'], 0, 10),
        ];
        foreach ($values as $key => $actual) {
            $f = $filters[$key] ?? null;
            if (! is_array($f) || ! isset($f['operator'])) {
                continue;
            }
            $want = $f['value'] ?? null;
            $list = array_map('strval', (array) $want);
            $ok = match ($f['operator']) {
                'in', 'eq' => $list === [] || in_array((string) $actual, $list, true),
                'nin', 'neq' => ! in_array((string) $actual, $list, true),
                'null' => $actual === null || $actual === '',
                'not_null' => $actual !== null && $actual !== '',
                'gt' => (string) $actual > ($list[0] ?? ''),
                'gte' => (string) $actual >= ($list[0] ?? ''),
                'lt' => (string) $actual < ($list[0] ?? ''),
                'lte' => (string) $actual <= ($list[0] ?? ''),
                'between' => (string) $actual >= ($list[0] ?? '') && (string) $actual <= ($list[1] ?? '9999'),
                default => true,
            };
            if (! $ok) {
                return false;
            }
        }

        return true;
    }
}
