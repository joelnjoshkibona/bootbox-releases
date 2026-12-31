<?php

namespace App\Modules\Core\Approvals\ApprovalDelegations\Services;

use App\Modules\Core\Approvals\ApprovalDelegations\ApprovalDelegationsModel;
use App\Modules\Core\Approvals\ApprovalDelegations\Delegations;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalRoster;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Services\ListServiceTrait;
use App\Platform\Support\Helpers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approvals › Delegations: hand your approvals to someone else for a period, for every request type or some.
 * it is asked of the delegate, who accepts or declines; either side may end it; only an accepted one counts. The
 * state is worked out from that and the dates (requested, declined, active, upcoming, expired; an ended one is expired).
 * Owners and Admins see and manage everyone's; others see the delegations from or to them and may only delegate their
 * own approvals.
 */
class ApprovalDelegationsWorkflowService
{
    use ListServiceTrait;

    protected static bool $locationScopeDisabled = true;

    protected static array $defaultListFilters = [];

    protected static array $filterableFields = ['delegator_user_id', 'valid_from', 'valid_to'];

    protected static array $sortableFields = ['valid_from', 'valid_to', 'created_at'];

    protected static array $eagerLoadRelationships = [];

    protected static array $searchableFields = [];

    public function filterFields(): array
    {
        return [
            ['key' => 'search', 'label' => 'Search', 'type' => 'text'],
            ['key' => 'state', 'label' => 'Status', 'type' => 'select', 'options' => [['value' => 'requested', 'label' => 'Asked'], ['value' => 'active', 'label' => 'Active'], ['value' => 'upcoming', 'label' => 'Upcoming'], ['value' => 'expired', 'label' => 'Expired']]],
            ['key' => 'from', 'label' => 'From', 'type' => 'select_paginated', 'module' => 'Users'],
            ['key' => 'starts', 'label' => 'Starts', 'type' => 'date'],
        ];
    }

    public function list(array $data): array
    {
        $data['params'] = (array) ($data['params'] ?? []);
        $data['filters'] = (array) ($data['filters'] ?? []);
        $userId = (int) Auth::id();
        $roster = $this->roster();
        $query = ApprovalDelegationsModel::query();
        if (! $roster->isOwnerOrAdmin($userId)) {
            $query->where(fn ($q) => $q->where('delegator_user_id', $userId)->orWhere('delegate_user_id', $userId));
        }

        $data['filters'] = $this->translateFilters($query, $data['filters']);
        $sort = ['starts' => 'valid_from', 'ends' => 'valid_to'][$data['params']['sort'] ?? 'starts'] ?? 'valid_from';
        $data['params']['sort'] = $sort;
        $data['params']['order'] = in_array($data['params']['order'] ?? 'desc', ['asc', 'desc'], true) ? ($data['params']['order'] ?? 'desc') : 'desc';

        $page = $this->processListQuery($data, $query, true, function (array $rows) use ($userId, $roster) {
            $models = ApprovalDelegationsModel::query()->with('requestTypes')->whereIn('id', array_column($rows, 'id'))->get()->keyBy('id');

            return array_map(fn ($row) => $this->row($models[$row['id']], $userId, $roster), $rows);
        });

        return Helpers::success($page, 'Records fetched successfully');
    }

    public function view(string $uuid): array
    {
        return Helpers::success($this->row($this->find($uuid), (int) Auth::id(), $this->roster()), 'Record fetched successfully');
    }

    /** POST /approval-delegations/create {from_uuid?, to_uuid, type_uuids, starts, ends, reason}. */
    public function create(array $data): array
    {
        $userId = (int) Auth::id();
        $roster = $this->roster();
        $valid = $this->validate($data, $userId, $roster);

        $delegation = DB::transaction(function () use ($valid, $userId) {
            $delegation = ApprovalDelegationsModel::query()->create([
                'delegator_user_id' => $valid['from'],
                'delegate_user_id' => $valid['to'],
                'valid_from' => $valid['starts'],
                'valid_to' => $valid['ends'],
                'reason' => $valid['reason'],
                'status' => ApprovalDelegationsModel::STATUS_REQUESTED, // asked, not imposed
                'created_by_id' => $userId,
            ]);
            $delegation->requestTypes()->sync($valid['types']);

            return $delegation;
        });
        Delegations::tell((int) $delegation->delegate_user_id, 'delegation.requested', $delegation);

        return Helpers::success($this->row($delegation->fresh('requestTypes'), $userId, $roster), 'Delegation asked', 201);
    }

    /** PUT /approval-delegations/{uuid}/edit: the same fields as create, for whoever may end it. */
    public function edit(string $uuid, array $data): array
    {
        $userId = (int) Auth::id();
        $roster = $this->roster();
        $delegation = $this->find($uuid);
        abort_unless($this->canChange($delegation, $userId, $roster), 403, __('Only the Owner, an Admin or the user who delegated can change this.'));
        abort_if($delegation->source_type !== null, 422, __('It was opened by its source; change that instead.'));
        $valid = $this->validate($data + ['from_uuid' => $this->uuidOf((int) $delegation->delegator_user_id)], $userId, $roster);

        DB::transaction(function () use ($delegation, $valid, $userId) {
            $delegation->update([
                'delegator_user_id' => $valid['from'],
                'delegate_user_id' => $valid['to'],
                'valid_from' => $valid['starts'],
                'valid_to' => $valid['ends'],
                'reason' => $valid['reason'],
                'updated_by_id' => $userId,
            ]);
            $delegation->requestTypes()->sync($valid['types']);
        });

        return Helpers::success($this->row($delegation->fresh('requestTypes'), $userId, $roster), 'Delegation saved');
    }

    /** POST /approval-delegations/{uuid}/end: it ends yesterday, so it reads Expired. */
    public function end(string $uuid): array
    {
        $userId = (int) Auth::id();
        $roster = $this->roster();
        $delegation = $this->find($uuid);
        abort_unless($this->canEnd($delegation, $userId, $roster), 403, __('Only the Owner, an Admin, the user who delegated or the delegate can end this.'));

        $yesterday = now()->subDay()->toDateString();
        $delegation->update([
            'valid_to' => $yesterday,
            'valid_from' => $delegation->valid_from?->toDateString() > $yesterday ? $yesterday : $delegation->valid_from,
            'status' => ApprovalDelegationsModel::STATUS_ENDED,
            'updated_by_id' => $userId,
        ]);
        if ($userId === (int) $delegation->delegate_user_id) {
            Delegations::tell((int) $delegation->delegator_user_id, 'delegation.answered', $delegation);
        }

        return Helpers::success($this->row($delegation->fresh('requestTypes'), $userId, $roster), 'Delegation ended');
    }

    /** POST /approval-delegations/{uuid}/accept | decline: the delegate's answer, while it is asked and not over. */
    public function answer(string $uuid, bool $accept): array
    {
        $userId = (int) Auth::id();
        $roster = $this->roster();
        $delegation = $this->find($uuid);
        abort_unless((int) $delegation->delegate_user_id === $userId, 403, __('Only the user asked can answer this.'));
        if (! $this->canAnswer($delegation, $userId)) {
            throw ValidationException::withMessages(['status' => [$this->state($delegation) === 'expired' ? __('It is over: there is nothing to answer.') : __('It was answered already.')]]);
        }
        $delegation->update([
            'status' => $accept ? ApprovalDelegationsModel::STATUS_ACCEPTED : ApprovalDelegationsModel::STATUS_DECLINED,
            'answered_at' => now(),
            'updated_by_id' => $userId,
        ]);
        Delegations::tell((int) $delegation->delegator_user_id, 'delegation.answered', $delegation);

        return Helpers::success($this->row($delegation->fresh('requestTypes'), $userId, $roster), $accept ? 'Delegation accepted' : 'Delegation declined');
    }

    /** GET /approval-delegations/mine: the ones to and from me that are not over, the asked ones first. */
    public function mine(): array
    {
        $userId = (int) Auth::id();
        $roster = $this->roster();
        $rows = ApprovalDelegationsModel::query()->with('requestTypes')
            ->where(fn ($q) => $q->where('delegator_user_id', $userId)->orWhere('delegate_user_id', $userId))
            ->whereDate('valid_to', '>=', now()->toDateString())
            ->whereNotIn('status', [ApprovalDelegationsModel::STATUS_ENDED, ApprovalDelegationsModel::STATUS_REVOKED])
            ->orderBy('valid_from')->orderBy('id')->get()
            ->map(fn ($d) => $this->row($d, $userId, $roster))
            ->sortBy(fn ($r) => $r['can_answer'] ? 0 : 1)->values()->all();

        return Helpers::success(['data' => $rows, 'asked' => count(array_filter($rows, fn ($r) => $r['can_answer']))], 'Records fetched successfully');
    }

    public function state(ApprovalDelegationsModel $delegation): string
    {
        $today = now()->toDateString();
        if ($delegation->status === ApprovalDelegationsModel::STATUS_DECLINED) {
            return 'declined';
        }
        if ($delegation->valid_to?->toDateString() < $today || ! in_array($delegation->status, [ApprovalDelegationsModel::STATUS_REQUESTED, ...ApprovalDelegationsModel::COUNTING], true)
            || ! Delegations::sourceHolds($delegation)) {
            return 'expired';
        }
        if ($delegation->status === ApprovalDelegationsModel::STATUS_REQUESTED) {
            return 'requested';
        }

        return $delegation->valid_from?->toDateString() > $today ? 'upcoming' : 'active';
    }

    public function row(ApprovalDelegationsModel $delegation, int $viewerId, ApprovalRoster $roster): array
    {
        return [
            'uuid' => $delegation->uuid,
            'from' => $roster->user((int) $delegation->delegator_user_id),
            'to' => $roster->user((int) $delegation->delegate_user_id),
            'types' => $delegation->requestTypes->sortBy('name')->map(fn ($t) => ['uuid' => $t->uuid, 'name' => $t->name])->values()->all(),
            'starts' => $delegation->valid_from?->toDateString(),
            'ends' => $delegation->valid_to?->toDateString(),
            'reason' => $delegation->reason,
            'state' => $this->state($delegation),
            'can_end' => ! in_array($this->state($delegation), ['expired', 'declined'], true) && $this->canEnd($delegation, $viewerId, $roster),
            // the delegate answers an asked one; what opened it (a leave); whether it also lets them act as the delegator
            'can_answer' => $this->canAnswer($delegation, $viewerId),
            'source' => $delegation->source_type !== null ? ['type' => class_basename($delegation->source_type), 'label' => $delegation->reason] : null,
            'acting_as' => (bool) $delegation->acting_as,
        ];
    }

    private function canAnswer(ApprovalDelegationsModel $delegation, int $userId): bool
    {
        return (int) $delegation->delegate_user_id === $userId && $this->state($delegation) === 'requested';
    }

    /** Change it: the Owner, an Admin or the delegator. */
    private function canChange(ApprovalDelegationsModel $delegation, int $userId, ApprovalRoster $roster): bool
    {
        return $roster->isOwnerOrAdmin($userId) || (int) $delegation->delegator_user_id === $userId;
    }

    /** End it: whoever may change it, or the delegate (either side). */
    private function canEnd(ApprovalDelegationsModel $delegation, int $userId, ApprovalRoster $roster): bool
    {
        return $this->canChange($delegation, $userId, $roster) || (int) $delegation->delegate_user_id === $userId;
    }

    /** @return array{from: int, to: int, types: int[], starts: string, ends: string, reason: ?string} */
    private function validate(array $data, int $userId, ApprovalRoster $roster): array
    {
        $valid = validator($data, [
            'from_uuid' => ['nullable', 'string'],
            'to_uuid' => ['required', 'string'],
            'type_uuids' => ['nullable', 'array'],
            'type_uuids.*' => ['string'],
            'starts' => ['nullable', 'date_format:Y-m-d'],
            'ends' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], [
            'to_uuid.required' => __('Choose who approves for you.'),
            'ends.required' => __('Choose an end date.'),
        ])->validate();

        $organizationId = $roster->organizationId;
        $user = fn (?string $uuid) => $uuid ? $this->userId($uuid, $organizationId) : null;

        $from = $userId;
        if (! empty($valid['from_uuid']) && $valid['from_uuid'] !== $this->uuidOf($userId)) {
            if (! $roster->isOwnerOrAdmin($userId)) {
                throw ValidationException::withMessages(['from_uuid' => [__('You can only hand on your own approvals.')]]);
            }
            $from = $user($valid['from_uuid']) ?? throw ValidationException::withMessages(['from_uuid' => [__('Pick someone in this organization.')]]);
        }
        $to = $user($valid['to_uuid']) ?? throw ValidationException::withMessages(['to_uuid' => [__('Pick someone in this organization.')]]);
        if ($to === $from) {
            throw ValidationException::withMessages(['to_uuid' => [__('Pick someone else.')]]);
        }

        $starts = $valid['starts'] ?? now()->toDateString();
        if ($valid['ends'] < $starts) {
            throw ValidationException::withMessages(['ends' => [__('Ends before it starts.')]]);
        }

        $uuids = array_values(array_unique($valid['type_uuids'] ?? []));
        $types = RequestTypesModel::query()->whereIn('uuid', $uuids)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (count($types) !== count($uuids)) {
            throw ValidationException::withMessages(['type_uuids' => [__('Pick request types from the list.')]]);
        }

        return ['from' => $from, 'to' => $to, 'types' => $types, 'starts' => $starts, 'ends' => $valid['ends'], 'reason' => isset($valid['reason']) ? (trim($valid['reason']) ?: null) : null];
    }

    /** state (in), from (user uuid), starts (date ops), search (both names and the reason). */
    private function translateFilters(Builder $query, array $filters): array
    {
        $out = [];
        $today = now()->toDateString();
        foreach ($filters as $key => $criteria) {
            $operator = is_array($criteria) && isset($criteria['operator']) ? $criteria['operator'] : 'eq';
            $value = is_array($criteria) && array_key_exists('value', $criteria) ? $criteria['value'] : $criteria;
            switch ($key) {
                case 'search':
                    $term = trim((string) (is_array($value) ? ($value[0] ?? '') : $value));
                    if ($term !== '') {
                        $like = '%'.$term.'%';
                        $query->where(fn ($q) => $q->where('reason', 'like', $like)
                            ->orWhereHas('delegatorUser', fn ($u) => $u->where('name', 'like', $like))
                            ->orWhereHas('delegateUser', fn ($u) => $u->where('name', 'like', $like)));
                    }
                    break;
                case 'state':
                    $states = array_values(array_intersect(['requested', 'declined', 'active', 'upcoming', 'expired'], (array) $value));
                    $counting = ApprovalDelegationsModel::COUNTING;
                    $requested = ApprovalDelegationsModel::STATUS_REQUESTED;
                    $query->where(function ($q) use ($states, $today, $counting, $requested) {
                        $q->whereRaw('1 = 0');
                        if (in_array('requested', $states, true)) {
                            $q->orWhere(fn ($w) => $w->where('status', $requested)->whereDate('valid_to', '>=', $today));
                        }
                        if (in_array('declined', $states, true)) {
                            $q->orWhere('status', ApprovalDelegationsModel::STATUS_DECLINED);
                        }
                        if (in_array('active', $states, true)) {
                            $q->orWhere(fn ($w) => $w->whereIn('status', $counting)->whereDate('valid_from', '<=', $today)->whereDate('valid_to', '>=', $today));
                        }
                        if (in_array('upcoming', $states, true)) {
                            $q->orWhere(fn ($w) => $w->whereIn('status', $counting)->whereDate('valid_from', '>', $today)->whereDate('valid_to', '>=', $today));
                        }
                        if (in_array('expired', $states, true)) {
                            $q->orWhere(fn ($w) => $w->whereNotIn('status', [...$counting, $requested, ApprovalDelegationsModel::STATUS_DECLINED])
                                ->orWhere(fn ($p) => $p->where('status', '!=', ApprovalDelegationsModel::STATUS_DECLINED)->whereDate('valid_to', '<', $today)));
                        }
                    });
                    break;
                case 'from':
                    $ids = DB::table('users')->whereIn('uuid', array_filter((array) $value, 'is_string'))->pluck('id')->all();
                    $out['delegator_user_id'] = ['operator' => 'in', 'value' => $ids ?: [0]];
                    break;
                case 'starts':
                    $out['valid_from'] = ['operator' => $operator, 'value' => $value];
                    break;
            }
        }

        return $out;
    }

    private function userId(string $uuid, int $organizationId): ?int
    {
        $user = UsersModel::query()->where('uuid', $uuid)->first();

        return $user && Organizations::assignments($user, $organizationId)->exists() ? (int) $user->id : null;
    }

    private function uuidOf(int $userId): ?string
    {
        return DB::table('users')->where('id', $userId)->value('uuid');
    }

    private function find(string $uuid): ApprovalDelegationsModel
    {
        $userId = (int) Auth::id();
        $delegation = ApprovalDelegationsModel::query()->with('requestTypes')->where('uuid', $uuid)->first();
        if (! $delegation || (! $this->roster()->isOwnerOrAdmin($userId) && ! in_array($userId, [(int) $delegation->delegator_user_id, (int) $delegation->delegate_user_id], true))) {
            abort(404, __('Record not found'));
        }

        return $delegation;
    }

    private function roster(): ApprovalRoster
    {
        return ApprovalRoster::for((int) CurrentOrganization::instance()->id());
    }
}
