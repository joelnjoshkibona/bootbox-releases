<?php

namespace App\Modules\Core\Approvals\Requests;

use App\Http\Controllers\Controller;
use App\Modules\Core\Approvals\Requests\Engine\ApprovalGateService;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The generic approval gate behind useApprovalGate. Authorization is the gated action's own permission at the
 * subject's location (checked by the action), so these routes only need a signed-in member.
 */
class ApprovalGateController extends Controller
{
    /** GET /approvals/gate?action=Forms.publish&subject_type=form&subject_id={uuid} */
    public function check(Request $request): JsonResponse
    {
        $result = Helpers::success(app(ApprovalGateService::class)->check($request->all()));

        return response()->json($result, $result['code']);
    }

    /** POST /approvals/gate/requests {action, subject_type, subject_id, note?} */
    public function send(Request $request): JsonResponse
    {
        try {
            [$created, $open] = app(ApprovalGateService::class)->request($request->all());
        } catch (ApplicationException $e) {
            $result = Helpers::error($e->getMessage(), 422, $e->getData());

            return response()->json($result, $result['code']);
        }

        $result = $open
            ? Helpers::error('This already has an open request.', 409, app(ApprovalGateService::class)->present($open))
            : Helpers::success(app(ApprovalGateService::class)->present($created), 'Request sent', 201);

        return response()->json($result, $result['code']);
    }
}
