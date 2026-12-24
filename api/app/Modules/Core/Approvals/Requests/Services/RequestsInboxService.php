<?php

namespace App\Modules\Core\Approvals\Requests\Services;

use App\Modules\Core\Approvals\Requests\Engine\ApprovalEngine;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalRoster;
use App\Modules\Core\Approvals\Requests\Engine\RequestPresenter;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The approvals inbox: GET /requests/list with params[scope] =
 *   waiting  open requests whose current step the signed-in user can act on (directly or through an active
 *            delegation) and has not acted on yet;
 *   mine     requested by them;
 *   all      everything for the Owner and Admins, else their locations (the record scope) and their own.
 * The location scope is applied here per scope, so the list's own location filtering is off. Beside the page:
 * counts {waiting, mine} and see_all.
 */
class RequestsInboxService
{
    use ListServiceTrait;

    protected static bool $locationScopeDisabled = true;

    protected static array $defaultListFilters = [];

    protected static array $filterableFields = ['status', 'request_type_id', 'location_id', 'requester_id', 'created_at'];

    protected static array $sortableFields = ['created_at', 'number'];

    protected static array $eagerLoadRelationships = ['requestType', 'location'];

    /** Search is handled here (number, subject label, requester name), not by the trait. */
    protected static array $searchableFields = [];

    public function filterFields(): array
    {
        return [
            ['key' => 'search', 'label' => 'Search', 'type' => 'text'],
            ['key' => 'status', 'label' => 'Status', 'type' => 'select', 'options' => collect(['submitted' => 'Submitted', 'in_review' => 'In review', 'approved' => 'Approved', 'rejected' => 'Rejected', 'canceled' => 'Canceled'])->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values()],
            ['key' => 'type', 'label' => 'Type', 'type' => 'select', 'options' => RequestTypesModel::query()->orderBy('name')->get(['uuid', 'name'])->map(fn ($t) => ['value' => $t->uuid, 'label' => $t->name])],
            ['key' => 'location', 'label' => 'Location', 'type' => 'select_paginated', 'module' => 'Locations'],
            ['key' => 'requester', 'label' => 'Requester', 'type' => 'select_paginated', 'module' => 'Users'],
            ['key' => 'created_at', 'label' => 'Raised', 'type' => 'date'],
        ];
    }

    public function execute(array $data): array
    {
        $data['params'] = (array) ($data['params'] ?? []);
        $data['filters'] = (array) ($data['filters'] ?? []);
        validator($data, [
            'params.scope' => ['nullable', 'in:waiting,mine,all'],
            'params.page' => ['nullable', 'integer'],
            'params.per_page' => ['nullable', 'integer'],
        ])->validate();

        $userId = (int) Auth::id();
        $roster = ApprovalRoster::for((int) CurrentOrganization::instance()->id());
        $scope = $data['params']['scope'] ?? 'all';
        $waitingIds = $this->waitingIds($userId, $roster);

        $query = RequestsModel::query();
        match ($scope) {
            'waiting' => $query->whereIn('id', $waitingIds ?: [0]),
            'mine' => $query->where('requester_id', $userId),
            default => $this->scopeAll($query, $userId, $roster),
        };

        $data['filters'] = $this->translateFilters($query, $data['filters']);
        $data['params']['sort'] = in_array($data['params']['sort'] ?? null, self::$sortableFields, true) ? $data['params']['sort'] : 'created_at';

        $stepsByType = collect();
        $page = $this->processListQuery($data, $query, true, function (array $rows) use ($userId, $roster, &$stepsByType) {
            $requests = RequestsModel::query()->with(['requestType', 'location'])->whereIn('id', array_column($rows, 'id'))->get()->keyBy('id');
            $stepsByType = RequestTypeStepsModel::query()->whereIn('request_type_id', $requests->pluck('request_type_id')->unique())
                ->orderBy('step_no')->get()->groupBy('request_type_id');

            return array_map(fn ($row) => RequestPresenter::row($requests[$row['id']], $userId, $roster, $stepsByType), $rows);
        });

        $page['counts'] = [
            'waiting' => count($waitingIds),
            'mine' => RequestsModel::query()->where('requester_id', $userId)->count(),
        ];
        $page['see_all'] = $roster->isOwnerOrAdmin($userId);

        return Helpers::success($page, 'Records fetched successfully');
    }

    /** @return int[] open requests the user can act on now */
    public function waitingIds(int $userId, ApprovalRoster $roster): array
    {
        $ids = [];
        $open = RequestsModel::query()->whereIn('status', ApprovalEngine::OPEN)->where('requester_id', '!=', $userId)->get();
        foreach ($open as $request) {
            if (ApprovalEngine::actingFor($request, $userId, $roster) !== null) {
                $ids[] = (int) $request->id;
            }
        }

        return $ids;
    }

    private function scopeAll(Builder $query, int $userId, ApprovalRoster $roster): void
    {
        if ($roster->isOwnerOrAdmin($userId)) {
            return;
        }
        $visible = RequestsModel::applyRecordScope(RequestsModel::query())->select('requests.id');
        $query->where(fn ($q) => $q->where('requester_id', $userId)->orWhereIn('id', $visible));
    }

    /** search, type (uuid), location (uuid), requester (uuid) become columns the trait filters on. */
    private function translateFilters(Builder $query, array $filters): array
    {
        $out = [];
        foreach ($filters as $key => $criteria) {
            $operator = is_array($criteria) && isset($criteria['operator']) ? $criteria['operator'] : 'eq';
            $value = is_array($criteria) && array_key_exists('value', $criteria) ? $criteria['value'] : $criteria;

            if ($key === 'search') {
                $term = trim((string) (is_array($value) ? ($value[0] ?? '') : $value));
                if ($term !== '') {
                    $like = '%'.$term.'%';
                    $query->where(fn ($q) => $q->where('number', 'like', $like)
                        ->orWhere('subject_meta->label', 'like', $like)
                        ->orWhereHas('requester', fn ($r) => $r->where('name', 'like', $like)));
                }

                continue;
            }

            $map = ['type' => ['request_type_id', 'request_types'], 'location' => ['location_id', 'locations'], 'requester' => ['requester_id', 'users']];
            if (isset($map[$key])) {
                [$column, $table] = $map[$key];
                $uuids = array_values(array_filter((array) $value, fn ($v) => is_string($v) && $v !== ''));
                $ids = DB::table($table)->whereIn('uuid', $uuids)->pluck('id')->all();
                $out[$column] = ['operator' => in_array($operator, ['nin', 'neq'], true) ? 'nin' : 'in', 'value' => $ids ?: [0]];

                continue;
            }

            $out[$key] = $criteria;
        }

        return $out;
    }
}
