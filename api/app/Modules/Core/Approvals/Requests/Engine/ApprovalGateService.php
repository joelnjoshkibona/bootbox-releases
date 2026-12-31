<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\RequestTypes\RequestTypesModel;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Access\Roles\RolesModel;
use App\Modules\Kernel\Content\Statuses\StatusesModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Places\Locations\LocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;
use App\Platform\Support\ApplicationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * The generic approval gate behind useApprovalGate: asks whether an active workflow applies to an action on a
 * subject, and creates the request. The actions themselves live in ApprovalActions. A workflow applies when the
 * organization's request type for the action is Active, requires approval and has at least one step.
 */
class ApprovalGateService
{
    /**
     * The organization's active workflow for an action on a subject, or null (the action then runs directly). A workflow
     * that applies to location-owned subjects only (scope "location") skips subjects without a location. The Owner's own
     * actions never need approval.
     */
    public function workflow(ApprovalAction $action, ?Model $subject = null): ?RequestTypesModel
    {
        if ($this->actorIsOwner()) {
            return null;
        }
        $type = RequestTypesModel::query()->where('code', $action->requestTypeCode())->where('status_id', StatusesModel::ACTIVE)->first();
        if (! $type || ! $type->requires_approval) {
            return null;
        }
        if ($type->scope === RequestTypesModel::SCOPE_LOCATION && $subject && $action->locationId($subject) === null) {
            return null;
        }

        return RequestTypeStepsModel::query()->where('request_type_id', $type->id)->exists() ? $type : null;
    }

    public function needsApproval(ApprovalAction $action, ?Model $subject = null): bool
    {
        return $this->workflow($action, $subject) !== null;
    }

    /** Whether the signed-in user holds the Owner main role in the current organization. */
    public function actorIsOwner(): bool
    {
        $user = Auth::user();
        $organizationId = CurrentOrganization::instance()->id();
        if (! $user instanceof UsersModel || ! $organizationId) {
            return false;
        }
        $roleId = Organizations::mainRoleId($user, $organizationId);
        $role = $roleId ? CurrentOrganization::instance()->outside(fn () => RolesModel::withoutGlobalScopes()->find($roleId)) : null;

        return (bool) $role?->isOwner();
    }

    /** Resolves `action` + `subject_type` + `subject_id` to the action handler and the subject (aborts 404 / 403 / 422). */
    public function resolve(array $input): array
    {
        $data = validator($input, [
            'action' => ['required', 'string'],
            'subject_type' => ['required', 'string'],
            'subject_id' => ['required', 'string'],
        ])->validate();

        $action = ApprovalActions::for($data['action']);
        if (! $action) {
            throw ValidationException::withMessages(['action' => [__('This action is not gated by approvals.')]]);
        }
        if ($action->subjectType() !== $data['subject_type']) {
            throw ValidationException::withMessages(['subject_type' => [__('This action is not about that kind of subject.')]]);
        }

        $subject = $action->find($data['subject_id']);
        $action->authorize($subject);

        return [$action, $subject];
    }

    /** @return array{needed: bool, open: ?array, preview: ?array} */
    public function check(array $input): array
    {
        [$action, $subject] = $this->resolve($input);
        $type = $this->workflow($action, $subject);
        if (! $type) {
            return ['needed' => false, 'open' => null, 'preview' => null];
        }

        $open = $this->openRequest($action, $subject, $type, null);

        return [
            'needed' => true,
            'open' => $open ? ['id' => $open->uuid, 'number' => $open->number, 'status' => $open->status] : null,
            'preview' => $this->preview($action, $subject, $type),
        ];
    }

    /**
     * Creates the request. Returns [request, openDuplicate]: when an open request for the same subject exists, no request is made.
     *
     * @return array{0: ?RequestsModel, 1: ?RequestsModel}
     */
    public function request(array $input): array
    {
        [$action, $subject] = $this->resolve($input);
        $type = $this->workflow($action, $subject) ?? throw new ApplicationException(__('No approval workflow applies to this action.'));

        $meta = $action->meta($subject, $input) + array_filter([
            'type' => $input['subject_type'] ?? null,
            'id' => isset($input['subject_id']) ? (string) $input['subject_id'] : null,
            'kind' => $action->subjectType(),
        ], fn ($v) => $v !== null);
        if ($open = $this->openRequest($action, $subject, $type, $meta)) {
            return [null, $open];
        }

        $note = isset($input['note']) ? trim((string) $input['note']) : null;
        $request = app(ApprovalService::class)->submit($subject, (int) $type->id, [], null, $note ?: null, $action->locationId($subject), $meta);

        return [$request, null];
    }

    /** The open (submitted / in review) request of this type for the subject that counts as a duplicate of $meta (null $meta = any). */
    public function openRequest(ApprovalAction $action, Model $subject, RequestTypesModel $type, ?array $meta): ?RequestsModel
    {
        return RequestsModel::query()
            ->where('subject_type', $subject::class)->where('subject_id', (string) $subject->getKey())
            ->where('request_type_id', $type->id)
            ->whereIn('status', [RequestsModel::STATUS_SUBMITTED, RequestsModel::STATUS_IN_REVIEW])
            ->latest('id')->get()
            ->first(fn (RequestsModel $r) => $meta === null || $action->isDuplicate((array) $r->subject_meta, $meta));
    }

    /** The route preview of "This needs approval": who each step would go to, for the signed-in requester at the subject's location. */
    public function preview(ApprovalAction $action, ?Model $subject, RequestTypesModel $type, ?string $label = null, ?int $locationId = null): array
    {
        // a batch has no one record: it says what it is called and where
        $label ??= $action->label($subject);
        $locationId ??= $subject === null ? null : $action->locationId($subject);
        $roster = ApprovalRoster::for((int) ($type->organization_id ?? CurrentOrganization::instance()->id()));
        $steps = RequestTypeStepsModel::query()->where('request_type_id', $type->id)->orderBy('step_no')->get();

        return [
            'typeName' => $type->name,
            'label' => $label,
            'icon' => $action->icon(),
            'effect' => $action->effect(),
            'location' => $subject === null ? ($locationId ? LocationsModel::query()->whereKey($locationId)->value('name') : null) : $action->locationName($subject),
            'steps' => $steps->map(function (RequestTypeStepsModel $step) use ($roster, $locationId) {
                $route = ApprovalRouting::resolve(
                    ApprovalRouting::approversOf($step, $roster),
                    (string) ($step->approver_combinator ?: RequestTypeStepsModel::COMBINATOR_OR),
                    max(1, (int) $step->required_approvals), $roster, $locationId, Auth::id() ? (int) Auth::id() : null
                );

                return [
                    'name' => RequestPresenter::stepName($step),
                    'users' => array_column($route['users'], 'name'),
                    'short' => $route['short'],
                    'escalated' => $route['escalated'],
                ];
            })->values()->all(),
        ];
    }

    /**
     * A request in the shape the web ApprovalRequest type of the gate expects (types.ts): the RequestView, plus the older
     * keys the gate dialog reads (id, typeName, subjectLabel, currentStep, actingFor).
     */
    public function present(RequestsModel $request): array
    {
        $view = RequestPresenter::view($request, (int) Auth::id());

        return $view + [
            'id' => $view['uuid'],
            'currentStep' => $view['current_step'],
            'typeName' => $view['type']['name'],
            'subjectLabel' => $view['subject']['label'],
            'actingFor' => $view['acting_for'],
        ];
    }
}
