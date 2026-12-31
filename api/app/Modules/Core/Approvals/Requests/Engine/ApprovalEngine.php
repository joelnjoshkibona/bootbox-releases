<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Modules\Core\Approvals\ApprovalDelegations\ApprovalDelegationsModel;
use App\Modules\Core\Approvals\ApprovalDelegations\Delegations;
use App\Modules\Core\Approvals\RequestApprovals\RequestApprovalsModel;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Actions\ActionGate;
use App\Platform\Support\ApplicationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The life of a request once submitted: opening a step, who may act now and as whom (directly or
 * under an active delegation), recording a decision, the Owner completing a short step, canceling and reminding.
 * Callers hold the transaction. Mirrors actingFor / decide / canComplete / completeStep in parts_appr.js.
 */
class ApprovalEngine
{
    public const OPEN = [RequestsModel::STATUS_SUBMITTED, RequestsModel::STATUS_IN_REVIEW];

    public const OWNER_COMPLETED = 'Completed by the Owner: not enough users can approve this step.';

    public static function isOpen(RequestsModel $request): bool
    {
        return in_array($request->status, self::OPEN, true);
    }

    public static function roster(RequestsModel $request): ApprovalRoster
    {
        return ApprovalRoster::for((int) ($request->organization_id ?? CurrentOrganization::instance()->id()));
    }

    /** @return Collection<int, RequestTypeStepsModel> the type's steps, in order */
    public static function steps(int $requestTypeId): Collection
    {
        return RequestTypeStepsModel::query()->where('request_type_id', $requestTypeId)->orderBy('step_no')->get()->values();
    }

    public static function currentStep(RequestsModel $request): ?RequestTypeStepsModel
    {
        return RequestTypeStepsModel::query()->where('request_type_id', $request->request_type_id)->where('step_no', $request->current_step)->first();
    }

    /** resolve() for one step of a request. */
    public static function route(RequestsModel $request, RequestTypeStepsModel $step, ApprovalRoster $roster): array
    {
        return ApprovalRouting::resolve(
            ApprovalRouting::approversOf($step, $roster),
            (string) ($step->approver_combinator ?: RequestTypeStepsModel::COMBINATOR_OR),
            max(1, (int) $step->required_approvals),
            $roster,
            $request->location_id ? (int) $request->location_id : null,
            $request->requester_id ? (int) $request->requester_id : null,
        );
    }

    /** @return int[] users who already decided the step (approver_user_id, whoever pressed the button) */
    public static function decidedBy(RequestsModel $request, int $stepNo): array
    {
        return RequestApprovalsModel::query()->where('request_id', $request->id)->where('step_no', $stepNo)
            ->where('decision', '!=', RequestApprovalsModel::DECISION_PENDING)
            ->pluck('approver_user_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /** @return int[] who has already decided on this step themselves, for themselves or as someone's delegate */
    public static function actedOn(RequestsModel $request, int $stepNo): array
    {
        return RequestApprovalsModel::query()->where('request_id', $request->id)->where('step_no', $stepNo)
            ->where('decision', '!=', RequestApprovalsModel::DECISION_PENDING)
            ->get(['approver_user_id', 'acted_by_user_id'])
            ->map(fn ($r) => (int) ($r->acted_by_user_id ?? $r->approver_user_id))->unique()->values()->all();
    }

    public static function approvedCount(RequestsModel $request, int $stepNo): int
    {
        return RequestApprovalsModel::query()->where('request_id', $request->id)->where('step_no', $stepNo)
            ->where('decision', RequestApprovalsModel::DECISION_APPROVED)
            ->distinct()->count('approver_user_id');
    }

    /**
     * Can $userId act on the request's current step now, and as whom: null | {self: true} | {self: false, for: user id,
     * until: date, delegation_id}. The requester never acts on their own request, not even for someone else. One user
     * gives at most one approval per step, for themselves or as a delegate, so a two-approver step always needs two
     * different users.
     */
    public static function actingFor(RequestsModel $request, int $userId, ApprovalRoster $roster, ?array $route = null): ?array
    {
        if (! self::isOpen($request) || (int) $request->requester_id === $userId) {
            return null;
        }
        $step = self::currentStep($request);
        if (! $step) {
            return null;
        }
        $route ??= self::route($request, $step, $roster);
        $approvers = array_column($route['users'], 'id');
        $done = self::decidedBy($request, (int) $step->step_no);
        if (in_array($userId, self::actedOn($request, (int) $step->step_no), true)) {
            return null;
        }

        if (in_array($userId, $approvers, true) && ! in_array($userId, $done, true)) {
            return ['self' => true];
        }

        foreach (self::delegationsTo($userId, (int) $request->request_type_id) as $delegation) {
            $from = (int) $delegation->delegator_user_id;
            if (in_array($from, $approvers, true) && ! in_array($from, $done, true) && $from !== (int) $request->requester_id) {
                return ['self' => false, 'for' => $from, 'until' => $delegation->valid_to?->toDateString(), 'delegation_id' => (int) $delegation->id];
            }
        }

        return null;
    }

    /** Accepted, in-date delegations to $userId that cover the request type (none listed = every type) and whose source holds. */
    public static function delegationsTo(int $userId, ?int $requestTypeId): Collection
    {
        return Delegations::holding(self::activeDelegations($requestTypeId)->where('delegate_user_id', $userId)->orderBy('id')->get());
    }

    /** @return int[] who may stand in for $delegatorId on this request type today */
    public static function delegatesOf(int $delegatorId, ?int $requestTypeId): array
    {
        return Delegations::holding(self::activeDelegations($requestTypeId)->where('delegator_user_id', $delegatorId)->get())
            ->pluck('delegate_user_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    private static function activeDelegations(?int $requestTypeId)
    {
        $today = now()->toDateString();

        return ApprovalDelegationsModel::query()
            ->whereIn('status', ApprovalDelegationsModel::COUNTING) // accepted (or legacy active)
            ->whereDate('valid_from', '<=', $today)->whereDate('valid_to', '>=', $today)
            ->where(function ($q) use ($requestTypeId) {
                $q->whereDoesntHave('requestTypes');
                if ($requestTypeId) {
                    $q->orWhereHas('requestTypes', fn ($t) => $t->where('request_types.id', $requestTypeId));
                }
            });
    }

    /**
     * Opens a step: writes a pending row for each user it resolves to (a snapshot; who may act is worked out live),
     * tells them (and their delegates) it is waiting, and tells the owners when it escalated or is short.
     */
    public static function openStep(RequestsModel $request, RequestTypeStepsModel $step, ApprovalRoster $roster): void
    {
        $route = self::route($request, $step, $roster);
        $existing = RequestApprovalsModel::query()->where('request_id', $request->id)->where('step_no', $step->step_no)
            ->pluck('approver_user_id')->map(fn ($id) => (int) $id)->all();

        foreach ($route['users'] as $approver) {
            if (in_array($approver['id'], $existing, true)) {
                continue;
            }
            RequestApprovalsModel::query()->create([
                'request_id' => $request->id,
                'step_no' => $step->step_no,
                'approver_user_id' => $approver['id'],
                'decision' => RequestApprovalsModel::DECISION_PENDING,
                'created_by_id' => $request->requester_id ?? UsersModel::SYSTEM,
            ]);
        }

        $waiting = self::withDelegates(array_column($route['users'], 'id'), $request);
        ApprovalNotifier::dispatch($request, ApprovalNotifier::EVENT_WAITING, $waiting, $step, $roster);
        if ($route['escalated'] || $route['short']) {
            ApprovalNotifier::dispatch($request, ApprovalNotifier::EVENT_ESCALATE, array_column(ApprovalRouting::owners($roster, (int) $request->requester_id), 'id'), $step, $roster);
        }
    }

    /** @return int[] the users plus whoever stands in for them today, never the requester */
    public static function withDelegates(array $userIds, RequestsModel $request): array
    {
        $all = $userIds;
        foreach ($userIds as $id) {
            $all = array_merge($all, self::delegatesOf((int) $id, (int) $request->request_type_id));
        }

        return array_values(array_unique(array_filter(array_map('intval', $all), fn ($id) => $id !== (int) $request->requester_id)));
    }

    /** Starts a freshly created request at its first step (status submitted), or approves it when the type has no steps. */
    public static function start(RequestsModel $request): void
    {
        $roster = self::roster($request);
        $first = self::steps((int) $request->request_type_id)->first();
        if (! $first) {
            $request->update(['status' => RequestsModel::STATUS_APPROVED]);
            self::hook($request, 'onRequestApproved');

            return;
        }
        $request->update(['status' => RequestsModel::STATUS_SUBMITTED, 'current_step' => $first->step_no]);
        self::openStep($request, $first, $roster);
    }

    /**
     * Records a decision by $user: approve or reject (a reason is required to reject). 403 when they cannot act,
     * 422 when the request is closed or they already decided this step.
     */
    public static function decide(RequestsModel $request, UsersModel $user, string $decision, ?string $comment): void
    {
        if (! self::isOpen($request)) {
            throw new ApplicationException(__("This request isn't awaiting a decision."));
        }
        $roster = self::roster($request);
        $step = self::currentStep($request) ?? throw new ApplicationException(__("This request isn't awaiting a decision."));
        $route = self::route($request, $step, $roster);
        $acting = self::actingFor($request, (int) $user->id, $roster, $route);
        if (! $acting) {
            if (in_array((int) $user->id, array_column($route['users'], 'id'), true) && in_array((int) $user->id, self::decidedBy($request, (int) $step->step_no), true)) {
                throw new ApplicationException(__('You have already acted on this step.'));
            }
            abort(403, __('You are not an approver for this step.'));
        }

        $approverId = $acting['self'] ? (int) $user->id : (int) $acting['for'];
        $row = RequestApprovalsModel::query()->where('request_id', $request->id)->where('step_no', $step->step_no)
            ->where('approver_user_id', $approverId)->lockForUpdate()->first()
            ?? new RequestApprovalsModel([
                'request_id' => $request->id,
                'step_no' => $step->step_no,
                'approver_user_id' => $approverId,
                'created_by_id' => $user->id,
            ]);
        $row->fill([
            'decision' => $decision === 'reject' ? RequestApprovalsModel::DECISION_REJECTED : RequestApprovalsModel::DECISION_APPROVED,
            'comment' => $comment !== null && trim($comment) !== '' ? trim($comment) : null,
            'acted_at' => now(),
            'acted_by_user_id' => $user->id,
            'approval_delegation_id' => $acting['self'] ? null : $acting['delegation_id'],
            'updated_by_id' => $user->id,
        ])->save();

        if ($decision === 'reject') {
            $request->update(['status' => RequestsModel::STATUS_REJECTED, 'updated_by_id' => $user->id]);
            self::hook($request, 'onRequestRejected');
            ApprovalNotifier::dispatch($request, ApprovalNotifier::EVENT_DECISION, [(int) $request->requester_id], null, $roster);

            return;
        }

        if (self::approvedCount($request, (int) $step->step_no) >= $route['need']) {
            self::advance($request, $step, $roster);
        } else {
            $request->update(['status' => RequestsModel::STATUS_IN_REVIEW]);
        }
    }

    /** an Owner, on a short step that already has every approval it can get. */
    public static function canComplete(RequestsModel $request, int $userId, ApprovalRoster $roster, ?array $route = null): bool
    {
        if (! self::isOpen($request) || ! $roster->isOwner($userId)) {
            return false;
        }
        $step = self::currentStep($request);
        if (! $step) {
            return false;
        }
        $route ??= self::route($request, $step, $roster);

        return $route['short'] && self::approvedCount($request, (int) $step->step_no) >= $route['need'];
    }

    /** the Owner completes a short step, logged as is_owner_override. */
    public static function completeStep(RequestsModel $request, UsersModel $user): void
    {
        $roster = self::roster($request);
        if (! self::canComplete($request, (int) $user->id, $roster)) {
            abort(403, __('Only the Owner can complete this step, once it has every approval it can get.'));
        }
        $step = self::currentStep($request);
        $row = RequestApprovalsModel::query()->where('request_id', $request->id)->where('step_no', $step->step_no)
            ->where('approver_user_id', $user->id)->first()
            ?? new RequestApprovalsModel(['request_id' => $request->id, 'step_no' => $step->step_no, 'approver_user_id' => $user->id, 'created_by_id' => $user->id]);
        $row->fill([
            'decision' => RequestApprovalsModel::DECISION_APPROVED,
            'comment' => self::OWNER_COMPLETED,
            'acted_at' => now(),
            'acted_by_user_id' => $user->id,
            'approval_delegation_id' => null,
            'is_owner_override' => true,
            'updated_by_id' => $user->id,
        ])->save();

        self::advance($request, $step, $roster);
    }

    public static function cancel(RequestsModel $request, UsersModel $user): void
    {
        if ((int) $request->requester_id !== (int) $user->id) {
            abort(403, __('Only the user who asked can cancel this request.'));
        }
        if (! self::isOpen($request)) {
            throw new ApplicationException(__("This request isn't open any more."));
        }
        $request->update(['status' => RequestsModel::STATUS_CANCELED, 'updated_by_id' => $user->id]);
        self::hook($request, 'onRequestCanceled');
    }

    public static function canRemind(RequestsModel $request, int $userId, ApprovalRoster $roster): bool
    {
        return self::isOpen($request) && ((int) $request->requester_id === $userId || $roster->isOwnerOrAdmin($userId));
    }

    /** "Remind now": the approvers of the current step who have not acted (and their delegates). */
    public static function remind(RequestsModel $request, UsersModel $user): void
    {
        $roster = self::roster($request);
        if (! self::canRemind($request, (int) $user->id, $roster)) {
            abort(403, __('Only the user who asked, the Owner or an Admin can send a reminder.'));
        }
        self::sendReminder($request, $roster);
    }

    /** @return int how many users were reminded */
    public static function sendReminder(RequestsModel $request, ApprovalRoster $roster): int
    {
        $step = self::currentStep($request);
        if (! $step) {
            return 0;
        }
        $route = self::route($request, $step, $roster);
        $done = self::decidedBy($request, (int) $step->step_no);
        $to = self::withDelegates(array_values(array_diff(array_column($route['users'], 'id'), $done)), $request);
        ApprovalNotifier::dispatch($request, ApprovalNotifier::EVENT_REMIND, $to, $step, $roster);

        return count($to);
    }

    /** The step is done: open the next one, or approve the request and run the action's effect. */
    private static function advance(RequestsModel $request, RequestTypeStepsModel $step, ApprovalRoster $roster): void
    {
        $next = RequestTypeStepsModel::query()->where('request_type_id', $request->request_type_id)
            ->where('step_no', '>', $step->step_no)->orderBy('step_no')->first();

        if ($next) {
            $request->update(['status' => RequestsModel::STATUS_IN_REVIEW, 'current_step' => $next->step_no]);
            self::openStep($request, $next, $roster);

            return;
        }

        $request->update(['status' => RequestsModel::STATUS_APPROVED]);
        self::hook($request, 'onRequestApproved');
        ApprovalNotifier::dispatch($request, ApprovalNotifier::EVENT_DECISION, [(int) $request->requester_id], null, $roster);
    }

    /**
     * Runs the gated action's effect (onRequestApproved / onRequestRejected / onRequestCanceled): the registered
     * ApprovalAction whose workflow code is the type's code, else a method of the same name on the subject model. An
     * action that no longer applies (ActionNotRun) leaves its reason on the request.
     */
    public static function hook(RequestsModel $request, string $method): void
    {
        $type = RequestTypesModel::withoutGlobalScopes()->find($request->request_type_id);
        $subject = $request->subject_type && $request->subject_id && class_exists($request->subject_type) ? $request->subject()->first() : null;
        $action = $type ? ApprovalActions::forCode((string) $type->code) : null;

        // what the approved action does is part of it: its own steps are not held back for another approval
        $effect = match (true) {
            BatchRequests::of($request) !== null => method_exists(BatchRequests::class, $method) ? fn () => app(BatchRequests::class)->{$method}($request) : null,
            $action !== null && method_exists($action, $method) => fn () => $action->{$method}($request, $subject),
            $subject !== null && method_exists($subject, $method) => fn () => $subject->{$method}($request),
            default => null,
        };
        if ($effect === null) {
            return;
        }
        try {
            // why it was not run is kept on the request: in the language of the user who asked
            UsersModel::inTheirLanguage((int) $request->requester_id, fn () => DB::transaction(fn () => ActionGate::within($effect)));
        } catch (ActionNotRun $e) {
            $request->update(['not_run_reason' => $e->getMessage()]);
        }
    }
}
