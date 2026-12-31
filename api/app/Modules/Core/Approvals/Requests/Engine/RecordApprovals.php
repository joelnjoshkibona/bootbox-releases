<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Modules\Core\Approvals\RequestApprovals\RequestApprovalsModel;
use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\ApplicationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records that wait for approval on their own page (a product's quotes, tasks, transfers…) share one way through
 * the approval engine: raise() submits the record's request when its workflow applies; decide() records the owner's
 * decision on the record's own page through the engine (whose last approval or rejection runs the action's hooks), or
 * runs the service directly when the request is gone (the workflow was switched off after it was raised).
 */
class RecordApprovals
{
    /**
     * Submits the record's request (requester $by, reason, the action's subject_meta) when the action's workflow
     * applies; returns null when it does not (the caller then applies the record at once).
     */
    public static function raise(ApprovalAction $action, Model $subject, ?string $reason, ?int $locationId, UsersModel $by): ?RequestsModel
    {
        $type = app(ApprovalGateService::class)->workflow($action, $subject);
        if (! $type) {
            return null;
        }

        return app(ApprovalService::class)->submit($subject, (int) $type->id, [], null, $reason, $locationId, $action->meta($subject, []), (int) $by->id);
    }

    /** The record's open (submitted / in review) request, newest first. */
    public static function open(Model $subject): ?RequestsModel
    {
        return RequestsModel::query()->where('subject_type', $subject::class)->where('subject_id', (string) $subject->getKey())
            ->whereIn('status', ApprovalEngine::OPEN)->latest('id')->first();
    }

    /** The record's latest request (any status), newest first. */
    public static function latest(Model $subject): ?RequestsModel
    {
        return RequestsModel::query()->where('subject_type', $subject::class)->where('subject_id', (string) $subject->getKey())->latest('id')->first();
    }

    /**
     * RequestBrief {uuid, number, status}: submitted reads waiting; in_review (a two-approver step with one approval) stays
     * in_review; approved, rejected, canceled as they are.
     */
    public static function brief(?RequestsModel $request): ?array
    {
        if (! $request) {
            return null;
        }

        return ['uuid' => $request->uuid, 'number' => $request->number, 'status' => $request->status === RequestsModel::STATUS_SUBMITTED ? 'waiting' : (string) $request->status];
    }

    /**
     * approve | reject on the record's page, in one transaction: through the engine when a request is open, else
     * $direct($user) runs the service's approve / reject itself.
     *
     * @param  callable(UsersModel): void  $direct
     */
    public static function decide(Model $subject, string $decision, ?string $comment, callable $direct): void
    {
        $user = Auth::user();
        $waiting = self::open($subject);
        DB::transaction(function () use ($waiting, $user, $decision, $comment, $direct) {
            if ($waiting) {
                ApprovalEngine::decide($waiting, $user, $decision, $comment);

                return;
            }
            $direct($user);
        });
    }

    /** The open request is canceled (its record was deleted). */
    public static function cancelOpen(Model $subject, ?UsersModel $by = null): void
    {
        $request = self::open($subject);
        $request?->update(['status' => RequestsModel::STATUS_CANCELED, 'updated_by_id' => $by?->id ?? Auth::id()]);
    }

    /** The comment of the request's rejection, 3+ characters, else 422 errors.comment "$message" (inbox rejections). */
    public static function rejectionReason(RequestsModel $request, string $message): string
    {
        $row = RequestApprovalsModel::query()->where('request_id', $request->id)->where('decision', RequestApprovalsModel::DECISION_REJECTED)
            ->orderByDesc('acted_at')->orderByDesc('id')->first();
        $reason = trim((string) ($row?->comment ?? ''));
        if (mb_strlen($reason) < 3) {
            throw ValidationException::withMessages(['comment' => [$message]]);
        }

        return $reason;
    }

    /** 422 message "Nothing is waiting for a decision." */
    public static function nothingWaiting(): never
    {
        throw new ApplicationException(__('Nothing is waiting for a decision.'));
    }
}
