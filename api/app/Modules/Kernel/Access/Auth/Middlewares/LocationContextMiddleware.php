<?php

namespace App\Modules\Kernel\Access\Auth\Middlewares;

use App\Modules\Kernel\Places\Locations\Services\LocationContextService;
use Closure;
use Illuminate\Http\Request;

class LocationContextMiddleware
{
    /**
     * Handle the incoming request.
     *
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! $user) {
            return $next($request);
        }

        // Get location from header, query, or body
        $locationId = $request->header('X-Location-Id')
            ?? $request->query('location_id')
            ?? $request->input('location_id');

        if ($locationId) {
            // Validate access
            if (! app(LocationContextService::class)->canUserAccessLocation($user, (int) $locationId)) {
                return response()->json([
                    'status' => false,
                    'message' => __('You do not have access to this location.'),
                    'data' => null,
                ], 403);
            }

            $request->merge(['location_context' => (int) $locationId]);
        } else {
            // Use primary location or consolidated view
            $primaryLocation = $user->primaryLocation;
            $request->merge([
                'location_context' => $primaryLocation?->location_id,
                'location_filter' => 'consolidated',
            ]);
        }

        return $next($request);
    }
}
