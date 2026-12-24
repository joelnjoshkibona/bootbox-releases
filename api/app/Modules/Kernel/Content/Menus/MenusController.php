<?php

namespace App\Modules\Kernel\Content\Menus;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Content\Menus\Services\MenusAccessCheckService;
use App\Modules\Kernel\Content\Menus\Services\MenusActivityListService;
use App\Modules\Kernel\Content\Menus\Services\MenusCreateService;
use App\Modules\Kernel\Content\Menus\Services\MenusDeleteService;
use App\Modules\Kernel\Content\Menus\Services\MenusEditService;
use App\Modules\Kernel\Content\Menus\Services\MenusListService;
use App\Modules\Kernel\Content\Menus\Services\MenusMineService;
use App\Modules\Kernel\Content\Menus\Services\MenusReorderService;
use App\Modules\Kernel\Content\Menus\Services\MenusViewService;
use App\Platform\Models\Concerns\HasActivityHistory;
use App\Platform\Support\Helpers;
use Illuminate\Http\Request;

class MenusController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = MenusActivityListService::class;

    /** The app sidebar's own call -- any authenticated user, no Menus.* permission required. */
    public function list(Request $request)
    {
        $result = app(MenusListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /** The signed-in user's own sidebar: the active tree with `visible` computed for them. */
    public function mine()
    {
        return response()->json(Helpers::success(
            app(MenusMineService::class)->execute(),
            __('messages.retrieved', ['resource' => __('messages.menus')])
        ));
    }

    /** Same data, gated by Menus.list -- the admin management UI's own call. */
    public function listAll(Request $request)
    {
        $result = app(MenusListService::class)->execute($request->all(), true);

        return response()->json($result, $result['code']);
    }

    public function createMenus(Request $request)
    {
        $result = app(MenusCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function viewMenus($uuid)
    {
        $result = app(MenusViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function editMenus(Request $request, $uuid)
    {
        $result = app(MenusEditService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteMenus(Request $request, $uuid)
    {
        $result = app(MenusDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function reorderMenus(Request $request)
    {
        $result = app(MenusReorderService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    /** the access simulator -- which top-level and child menus a role or a user sees. */
    public function accessCheck(Request $request)
    {
        return response()->json(Helpers::success(
            app(MenusAccessCheckService::class)->execute($request->query()),
            __('messages.retrieved', ['resource' => __('messages.menus')])
        ));
    }
}
