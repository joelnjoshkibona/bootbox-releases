<?php

namespace App\Modules\Core\Work\Dashboard\Services;

use App\Modules\Kernel\Places\LocationClosures\LocationClosuresModel;
use App\Modules\Kernel\Places\Locations\Services\LocationContextService;
use App\Modules\Kernel\Users\Users\UsersModel;
use Illuminate\Contracts\Database\Query\Builder as BuilderContract;
use Illuminate\Support\Facades\Auth;

/**
 * Which locations the Dashboard widgets count, for the signed-in user — the same rule every
 * list applies:
 *
 * - the locations the user can reach (their assignments and everything beneath them), narrowed to
 *   the location chosen in the sidebar switcher (X-Location-Id) and everything beneath it;
 * - PLUS records with no location at all, which every list shows to everyone
 *   ($locationScopeIncludesNull on the document list services).
 *
 * Records (e.g. approval requests) map onto their own location_id.
 *
 * Without a signed-in user (console, queued jobs) nothing is filtered.
 */
final class AnalyticsLocationScope
{
    /** @return int[]|null the location ids in view, or null for "no filter" */
    public static function locationIds(): ?array
    {
        $user = Auth::user();
        if (! $user instanceof UsersModel) {
            return null;
        }

        $ids = app(LocationContextService::class)->getUserAccessibleLocations($user, true);

        $selected = request()?->header('X-Location-Id');
        if ($selected) {
            $subtree = LocationClosuresModel::where('ancestor_id', (int) $selected)->pluck('descendant_id')->all();
            $ids = array_values(array_intersect($ids, array_merge([(int) $selected], $subtree)));
        }

        return array_map('intval', $ids);
    }

    /** Restrict $query to rows whose $column is in view, or empty. */
    public static function whereLocation(BuilderContract $query, string $column): BuilderContract
    {
        $ids = self::locationIds();
        if ($ids === null) {
            return $query;
        }

        return $query->where(fn ($q) => $q->whereIn($column, $ids)->orWhereNull($column));
    }
}
