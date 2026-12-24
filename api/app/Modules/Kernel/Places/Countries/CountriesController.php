<?php

namespace App\Modules\Kernel\Places\Countries;

use App\Http\Controllers\Controller;
use App\Modules\Kernel\Places\Countries\Services\CountriesActivityListService;
use App\Modules\Kernel\Places\Countries\Services\CountriesCreateService;
use App\Modules\Kernel\Places\Countries\Services\CountriesDeleteCheckService;
use App\Modules\Kernel\Places\Countries\Services\CountriesDeleteService;
use App\Modules\Kernel\Places\Countries\Services\CountriesEditService;
use App\Modules\Kernel\Places\Countries\Services\CountriesListService;
use App\Modules\Kernel\Places\Countries\Services\CountriesUpdateCountryCodesService;
use App\Modules\Kernel\Places\Countries\Services\CountriesViewService;
use App\Platform\Models\Concerns\HasActivityHistory;
// [generator:region:custom-imports:start]
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// [generator:region:custom-imports:end]

class CountriesController extends Controller
{
    use HasActivityHistory;

    protected string $activityServiceClass = CountriesActivityListService::class;

    public function listCountries(Request $request)
    {
        $result = app(CountriesListService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function bulkAction(Request $request)
    {
        $result = app(CountriesListService::class)->execute_bulkAction($request->all());

        return response()->json($result, $result['code']);
    }

    public function createCountries(Request $request)
    {
        $result = app(CountriesCreateService::class)->execute($request->all());

        return response()->json($result, $result['code']);
    }

    public function viewCountries($uuid)
    {
        $result = app(CountriesViewService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function editCountries(Request $request, $uuid)
    {
        $result = app(CountriesEditService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCountries(Request $request, $uuid)
    {
        $result = app(CountriesDeleteService::class)->execute($request->all(), ['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    public function deleteCheckCountries(Request $request, $uuid)
    {
        $result = app(CountriesDeleteCheckService::class)->execute(['uuid' => $uuid]);

        return response()->json($result, $result['code']);
    }

    // [generator:region:custom-methods:start]
    public function viewUpdateCountryCodes(Request $request, string $uuid): JsonResponse
    {
        $result = app(CountriesUpdateCountryCodesService::class)->execute($request->all(), $uuid);

        return response()->json($result, $result['code']);
    }
    // [generator:region:custom-methods:end]
}
