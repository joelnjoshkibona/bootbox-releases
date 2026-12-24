<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use Illuminate\Database\Eloquent\Model;

/**
 * One action that can sit behind an approval workflow: what it is about, who may start it, how its
 * request type is found and what the request snapshots. Declared in its module's module.json
 * ("approval_actions"); ApprovalActions finds it there.
 */
interface ApprovalAction
{
    /** The permission name the action is gated by, also the key clients send as `action`. */
    public function permission(): string;

    /** The subject type clients send (`form`, ...). */
    public function subjectType(): string;

    /** The workflow's name, as a new organization gets it ("Close a task", "Close a project"). */
    public function name(): string;

    /** request_types.code of the organization's workflow for this action. */
    public function requestTypeCode(): string;

    public function icon(): string;

    /** What happens once approved, shown in the approval dialog. */
    public function effect(): string;

    /** Finds the subject by the id clients use (404 when missing or another organization's). */
    public function find(string $id): Model;

    /** 403 unless the caller may start this action on the subject (the permission at the subject's location). */
    public function authorize(Model $subject): void;

    public function locationId(Model $subject): ?int;

    public function locationName(Model $subject): ?string;

    public function label(Model $subject): string;

    /**
     * The request's subject_meta: always `label`, plus whatever must be frozen at request time (a publish keeps the definition).
     * May throw ApplicationException (422) when the subject is not ready, e.g. a form with publish issues.
     */
    public function meta(Model $subject, array $input): array;

    /** Another open request counts as a duplicate when this says so (publish: same form; export: same format and filters). */
    public function isDuplicate(array $openMeta, array $newMeta): bool;

    /**
     * The effect, once the last step is approved (inside the approval's transaction). $subject is null when it is gone.
     * When it no longer applies, throw ActionNotRun with the reason: the request says it was not run, and why.
     */
    public function onRequestApproved(RequestsModel $request, ?Model $subject): void;

    /** What a rejection undoes (a closed task opens again, a transfer moves back, ...). */
    public function onRequestRejected(RequestsModel $request, ?Model $subject): void;
}
