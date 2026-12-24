<?php

namespace App\Modules\Core\Approvals\Requests\Engine;

use App\Modules\Core\Approvals\Requests\RequestsModel;
use App\Modules\Core\Approvals\RequestTypeSteps\RequestTypeStepsModel;
use App\Modules\Kernel\Organizations\Organizations\CurrentOrganization;
use App\Modules\Kernel\Organizations\Organizations\Organizations;
use App\Modules\Kernel\Users\UserLocations\UserLocationsModel;
use App\Modules\Kernel\Users\Users\UsersModel;

/**
 * 14.90 Approval Resolution: "who may act at a step, including active delegates". The rules live in ApprovalRouting
 * (who approves a step) and ApprovalEngine (who may act now, as whom); this keeps the older entry
 * points for their callers.
 */
class ApprovalResolutionService
{
    public function openStep(RequestsModel $request, int $stepNo): void
    {
        $step = RequestTypeStepsModel::query()->where('request_type_id', $request->request_type_id)->where('step_no', $stepNo)->first();
        if ($step) {
            ApprovalEngine::openStep($request, $step, ApprovalEngine::roster($request));
        }
    }

    public function mayAct(UsersModel $user, RequestsModel $request): bool
    {
        return ApprovalEngine::actingFor($request, (int) $user->id, ApprovalEngine::roster($request)) !== null;
    }

    /** Every user able to stand in for $delegatorId today on this request type (an active, in-date delegation covering it). */
    public function activeDelegatesOf(int $delegatorId, ?int $requestTypeId): array
    {
        return ApprovalEngine::delegatesOf($delegatorId, $requestTypeId);
    }

    /**
     * The users a step resolves to anywhere in the organization, without a request (no location, no requester): the
     * step's capacity set. $organizationId defaults to the current one.
     *
     * @return int[]
     */
    public function resolveNamedApprovers(RequestTypeStepsModel $step, ?int $organizationId = null): array
    {
        $organizationId ??= CurrentOrganization::instance()->id();
        if (! $organizationId) {
            return [];
        }
        $roster = ApprovalRoster::for($organizationId);
        $route = ApprovalRouting::resolve(
            ApprovalRouting::approversOf($step, $roster),
            (string) ($step->approver_combinator ?: RequestTypeStepsModel::COMBINATOR_OR),
            max(1, (int) $step->required_approvals), $roster, null, null
        );

        return $route['escalated'] ? [] : array_column($route['users'], 'id');
    }

    /**
     * Keeps the users assigned (user_locations) anywhere inside the organization, in one query.
     *
     * @param  int[]  $userIds
     * @return int[]
     */
    public function inOrganization(array $userIds, ?int $organizationId = null): array
    {
        $organizationId ??= CurrentOrganization::instance()->id();
        if (! $organizationId || ! $userIds) {
            return array_values($userIds);
        }

        $members = UserLocationsModel::query()->withoutGlobalScopes()
            ->whereIn('user_id', $userIds)
            ->whereIn('location_id', Organizations::locationIdsIn($organizationId))
            ->pluck('user_id')->map(fn ($id) => (int) $id)->unique()->all();

        return array_values(array_filter(array_map('intval', $userIds), fn ($id) => in_array($id, $members, true)));
    }
}
