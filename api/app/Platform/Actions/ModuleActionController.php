<?php

namespace App\Platform\Actions;

use App\Http\Controllers\Controller;
use App\Platform\Support\ApplicationException;
use App\Platform\Support\Helpers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** POST /{module}/{uuid}/{action} for every declared action (ActionRoutes). */
class ModuleActionController extends Controller
{
    public function run(Request $request, string $uuid): JsonResponse
    {
        ['module' => $module, 'key' => $key] = $request->route()->defaults['p84'];
        $record = ModuleActions::find($module, $uuid);
        try {
            $fresh = ModuleActions::run($module, $key, $record, $request->except('uuid'));
        } catch (ApprovalNeeded) {
            $result = ActionGate::refusal();

            return response()->json($result, $result['code']);
        } catch (ApplicationException $e) {
            $result = Helpers::error($e->getMessage(), 422, $e->getData());

            return response()->json($result, $result['code']);
        }
        $result = Helpers::success($fresh, (string) (ModuleActions::entry($module, $key)['label'] ?? $key));

        return response()->json($result, $result['code']);
    }
}
