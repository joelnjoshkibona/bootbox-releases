<?php

namespace App\Modules\Core\Approvals\Requests\Services;

use App\Modules\Core\Approvals\RequestApprovals\RequestApprovalsModel;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalEngine;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalNotifier;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalRoster;
use App\Modules\Core\Approvals\Requests\Engine\BatchRequests;
use App\Modules\Core\Approvals\Requests\Engine\RequestPresenter;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Messages\Notifications\NotificationDeliveriesModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The request page: view, approve / reject, the Owner completing a short step, cancel, remind now and
 * the Notifications tab. Every action answers the RequestView. A request is visible to whoever its location scope
 * lets see it, to its requester and to the users it is (or was) waiting for.
 */
class RequestsWorkflowService
{
    public function view(string $uuid): array
    {
        $request = $this->find($uuid);

        return Helpers::success(RequestPresenter::view($request, (int) Auth::id()), 'Record fetched successfully');
    }

    public function act(string $uuid, array $data): array
    {
        $valid = validator($data, [
            'decision' => ['required', 'string', 'in:approve,reject'],
            'comment' => ['nullable', 'string', 'max:2000', 'required_if:decision,reject'],
        ], [
            'comment.required_if' => __('Say why the request is being rejected.'),
        ])->validate();

        return $this->write($uuid, function (RequestsModel $request, UsersModel $user) use ($valid) {
            ApprovalEngine::decide($request, $user, $valid['decision'], $valid['comment'] ?? null);

            return $valid['decision'] === 'reject' ? __('Request rejected') : __('Decision recorded');
        });
    }

    public function completeStep(string $uuid): array
    {
        return $this->write($uuid, function (RequestsModel $request, UsersModel $user) {
            ApprovalEngine::completeStep($request, $user);

            return __('Step completed');
        });
    }

    public function cancel(string $uuid): array
    {
        return $this->write($uuid, function (RequestsModel $request, UsersModel $user) {
            ApprovalEngine::cancel($request, $user);

            return __('Request canceled');
        });
    }

    public function remind(string $uuid): array
    {
        return $this->write($uuid, function (RequestsModel $request, UsersModel $user) {
            ApprovalEngine::remind($request, $user);

            return __('Reminder sent');
        });
    }

    /** The records a request about many covers, 50 to a page. */
    public function rows(string $uuid, int $page): array
    {
        return Helpers::success(BatchRequests::rows($this->find($uuid), $page, 50)->all());
    }

    /** The Notifications tab: one group per user per send, newest first, and when the next reminder goes. */
    public function notifications(string $uuid): array
    {
        $request = $this->find($uuid);
        $roster = ApprovalEngine::roster($request);
        $quiet = ApprovalNotifier::quietHours();
        $stepNames = RequestTypeStepsModel::query()->where('request_type_id', $request->request_type_id)->get()
            ->mapWithKeys(fn ($s) => [(int) $s->step_no => RequestPresenter::stepName($s)]);
        $order = array_flip(ApprovalNotifier::CHANNELS);

        $groups = NotificationDeliveriesModel::query()
            ->where('notifiable_type', RequestsModel::class)->where('notifiable_id', $request->id)
            ->orderByDesc('created_at')->orderByDesc('id')->get()
            ->groupBy(fn ($d) => $d->batch.':'.$d->user_id)
            ->map(function ($rows) use ($roster, $quiet, $stepNames, $order) {
                $first = $rows->sortBy('id')->first();

                return [
                    'at' => $first->created_at?->toIso8601String(),
                    'event' => ['approval' => ApprovalNotifier::EVENT_WAITING, 'decision' => ApprovalNotifier::EVENT_DECISION][$first->event] ?? $first->event,
                    'to' => $roster->user((int) $first->user_id),
                    'step' => $first->step_no ? ($stepNames[(int) $first->step_no] ?? null) : null,
                    'items' => $rows->sortBy(fn ($d) => $order[$d->channel] ?? 9)->map(fn ($d) => [
                        'channel' => $d->channel,
                        'status' => $d->status === NotificationDeliveriesModel::STATUS_FAILED ? NotificationDeliveriesModel::STATUS_SKIPPED : $d->status,
                        'why' => ApprovalNotifier::why($d, $quiet),
                    ])->values()->all(),
                ];
            })->values()->all();

        return Helpers::success(['groups' => $groups, 'next_reminder' => ApprovalNotifier::nextReminder($request)], 'Records fetched successfully');
    }

    /** The request, if the signed-in user may see it (404 otherwise, like a missing one). */
    public function find(string $uuid, bool $lock = false): RequestsModel
    {
        $userId = (int) Auth::id();
        $request = RequestsModel::query()->where('uuid', $uuid)->when($lock, fn ($q) => $q->lockForUpdate())->first();
        if (! $request || ! $this->canSee($request, $userId)) {
            abort(404, __('Record not found'));
        }

        return $request;
    }

    public function canSee(RequestsModel $request, int $userId, ?ApprovalRoster $roster = null): bool
    {
        if ((int) $request->requester_id === $userId) {
            return true;
        }
        if (RequestsModel::applyRecordScope(RequestsModel::query()->whereKey($request->id))->exists()) {
            return true;
        }
        if (RequestApprovalsModel::query()->where('request_id', $request->id)
            ->where(fn ($q) => $q->where('approver_user_id', $userId)->orWhere('acted_by_user_id', $userId))->exists()) {
            return true;
        }

        return ApprovalEngine::actingFor($request, $userId, $roster ?? ApprovalEngine::roster($request)) !== null;
    }

    /** Runs a change on the locked request in one transaction and answers the RequestView. */
    private function write(string $uuid, \Closure $change): array
    {
        DB::beginTransaction();
        try {
            $request = $this->find($uuid, true);
            $user = UsersModel::query()->findOrFail(Auth::id());
            $message = $change($request, $user);
            DB::commit();
        } catch (ApplicationException $e) {
            DB::rollBack();

            return Helpers::error($e->getMessage(), 422, $e->getData());
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return Helpers::success(RequestPresenter::view($request->fresh(), (int) Auth::id()), $message);
    }
}
