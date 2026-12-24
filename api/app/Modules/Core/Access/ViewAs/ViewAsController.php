<?php

namespace App\Modules\Core\Access\ViewAs;

use App\Http\Controllers\Controller;
use App\Modules\Core\Access\ViewAs\Services\ViewAsCurrentService;
use App\Modules\Core\Access\ViewAs\Services\ViewAsExitService;
use App\Modules\Core\Access\ViewAs\Services\ViewAsOptionsService;
use App\Modules\Core\Access\ViewAs\Services\ViewAsPreviewService;
use App\Modules\Core\Access\ViewAs\Services\ViewAsStartService;
use App\Modules\Core\Access\ViewAs\Services\ViewAsUsersService;
use App\Platform\Support\Helpers;
use Illuminate\Http\Request;

class ViewAsController extends Controller
{
    public function start(Request $request)
    {
        return response()->json(Helpers::success(
            app(ViewAsStartService::class)->execute($request->all()),
            __('messages.view_as_started'),
            201
        ), 201);
    }

    public function exit()
    {
        return response()->json(Helpers::success(app(ViewAsExitService::class)->execute(), __('messages.view_as_ended')));
    }

    public function current()
    {
        return response()->json(Helpers::success(
            app(ViewAsCurrentService::class)->execute(),
            __('messages.retrieved', ['resource' => __('messages.view_as')])
        ));
    }

    public function preview(Request $request)
    {
        return response()->json(Helpers::success(
            app(ViewAsPreviewService::class)->execute($request->query()),
            __('messages.retrieved', ['resource' => __('messages.view_as')])
        ));
    }

    public function users(Request $request)
    {
        return response()->json(Helpers::success(
            app(ViewAsUsersService::class)->execute($request->query()),
            __('messages.retrieved', ['resource' => __('messages.view_as')])
        ));
    }

    public function options()
    {
        return response()->json(Helpers::success(
            app(ViewAsOptionsService::class)->execute(),
            __('messages.retrieved', ['resource' => __('messages.view_as')])
        ));
    }
}
