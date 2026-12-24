<?php

namespace App\Modules\Kernel\Organizations\Organizations;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Organizations\Organizations\Services\OrganizationEditService;
use App\Modules\Kernel\Organizations\Organizations\Services\OrganizationsCreateService;
use App\Modules\Kernel\Organizations\Organizations\Services\OrganizationsEnterService;
use App\Modules\Kernel\Organizations\Organizations\Services\OrganizationSettingsService;
use App\Modules\Kernel\Organizations\Organizations\Services\OrganizationSlugAvailableService;
use App\Modules\Kernel\Organizations\Organizations\Services\OrganizationsMineService;
use App\Platform\Support\Helpers;
use Illuminate\Http\Request;

class OrganizationsController extends Controller
{
    public function mine()
    {
        return response()->json(Helpers::success(
            app(OrganizationsMineService::class)->execute(),
            __('messages.retrieved', ['resource' => __('Organizations')])
        ));
    }

    public function enter(Request $request)
    {
        return response()->json(Helpers::success(
            app(OrganizationsEnterService::class)->execute($request->all()),
            __('messages.retrieved', ['resource' => __('Organization')])
        ));
    }

    public function slugAvailable(Request $request)
    {
        return response()->json(Helpers::success(
            app(OrganizationSlugAvailableService::class)->execute($request->query()),
            __('messages.retrieved', ['resource' => __('Slug')])
        ));
    }

    public function create(Request $request)
    {
        return response()->json(Helpers::success(
            app(OrganizationsCreateService::class)->execute($request->all()),
            __('messages.created', ['resource' => __('Organization')]),
            201
        ), 201);
    }

    public function showSettings()
    {
        return response()->json(Helpers::success(app(OrganizationSettingsService::class)->show(), __('messages.retrieved', ['resource' => __('Settings')])));
    }

    public function updateSettings(Request $request)
    {
        return response()->json(Helpers::success(app(OrganizationSettingsService::class)->update($request->all()), __('messages.updated', ['resource' => __('Settings')])));
    }

    public function edit(Request $request)
    {
        return response()->json(Helpers::success(app(OrganizationEditService::class)->execute($request->all()), __('messages.updated', ['resource' => __('Organization')])));
    }
}
