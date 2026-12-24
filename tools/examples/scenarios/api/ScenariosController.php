<?php

namespace App\Modules\Custom\Work\Scenarios;

use App\Http\Controllers\Controller;
use App\Modules\Custom\Work\Scenarios\Services\ScenariosIdCardService;
use Illuminate\Http\JsonResponse;

class ScenariosController extends Controller
{
    /** A user's ID card: a row action the product adds to Users. */
    public function idCard(string $uuid): JsonResponse
    {
        return response()->json(app(ScenariosIdCardService::class)->execute([], ['uuid' => $uuid]));
    }
}
