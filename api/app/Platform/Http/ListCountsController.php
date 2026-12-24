<?php

namespace App\Platform\Http;

use App\Platform\Modules\ModuleResolver;
use App\Platform\Support\Helpers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Generic value-counts endpoint for any module list.
 * Route: /list-counts/{module}?field=X&filters[...]
 *
 * The allowlist is exactly what listCounts() itself enforces --
 * {Module}ListService::countableFields(): the module's own $filterableFields
 * minus dotted (relationship/external-table) paths minus anything the model
 * declares $hidden. Counting runs through the module's own ListService, so
 * a module's own applyLocationFiltering()/scope overrides apply the same
 * way they do for its real list endpoint (unlike a generic implementation
 * that queried the database directly and bypassed per-module overrides).
 *
 * The counted field's own filter and $defaultListFilters entry are dropped
 * (see listCounts() docblock) -- every other filter/default/location scope
 * still applies. Results are capped at LIST_COUNTS_MAX_GROUPS
 * (meta.capped = true past the cap); a hand-written process() condition on
 * top of processListQuery() is NOT reflected here, only the generated
 * list's own scope.
 */
class ListCountsController
{
    /**
     * @return array Helpers::success()/Helpers::error() shape
     */
    public function handle(Request $request, string $module): array
    {
        try {
            $moduleName = Str::studly(str_replace('-', '_', $module));
            $modelClass = ModuleResolver::resolve($moduleName);

            $lastSeparator = $modelClass ? strrpos($modelClass, '\\') : false;
            $namespace = $lastSeparator === false ? '' : substr($modelClass, 0, $lastSeparator);
            $serviceClass = "{$namespace}\\Services\\{$moduleName}ListService";

            // Matches SelectController's own precedent (see selectFilterableFields()):
            // an unresolved module and "you can't use it" both return 403, so a
            // caller cannot distinguish "doesn't exist" from "not permitted" by
            // status code alone.
            if (! $modelClass || ! class_exists($serviceClass) || ! method_exists($serviceClass, 'listCounts')) {
                Log::warning('List-counts access denied — module has no countable list', [
                    'user_id' => auth()->id(),
                    'module' => $moduleName,
                    'ip' => $request->ip(),
                ]);

                return Helpers::error("Module '{$moduleName}' has no countable list", 403);
            }

            $permission = "{$moduleName}.list";
            if (! Gate::allows('permission', [$permission])) {
                Log::warning('Permission denied for list-counts module', [
                    'user_id' => auth()->id(),
                    'module' => $moduleName,
                    'permission' => $permission,
                    'ip' => $request->ip(),
                ]);

                return Helpers::error("Unauthorized to access {$moduleName}", 403);
            }

            $field = (string) $request->query('field', '');
            if (! in_array($field, app($serviceClass)->countableFields($modelClass::query()), true)) {
                return Helpers::error("Field '{$field}' is not countable for {$moduleName}", 400);
            }

            $filters = $request->input('filters', []);
            if (! is_array($filters)) {
                return Helpers::error('filters must be a map of column => criteria', 400);
            }

            return Helpers::success(
                app($serviceClass)->listCounts($modelClass::query(), $field, ['filters' => $filters] + $request->all()),
                'Counts retrieved successfully'
            );
        } catch (\Throwable $e) {
            // Never echo the exception message here -- unlike a plain 404/403
            // above, a listCounts() failure can carry a raw SQL error with
            // column/table names a caller has no allowlisted access to.
            Log::error('List-counts controller error', [
                'user_id' => auth()->id(),
                'module' => $module ?? 'unknown',
                'error' => $e->getMessage(),
            ]);

            return Helpers::error('Error fetching counts', 500);
        }
    }

    /**
     * Register the list-counts route with the same security middleware
     * shape as SelectController::registerRoutes().
     */
    public static function registerRoutes(): void
    {
        Route::middleware(['auth:sanctum', 'throttle:60,1,list-counts'])
            ->get('/list-counts/{module}', function (Request $request, string $module) {
                $controller = new self;
                $result = $controller->handle($request, $module);

                // Same reasoning as SelectController::registerRoutes() -- handle()
                // returns a plain Helpers::error()/success() array (a 'code' key,
                // never an actual HTTP response), so this must wrap it explicitly
                // or every error (403/400/500) would render as an HTTP 200.
                return response()->json($result, $result['code'] ?? 200);
            });
    }
}
