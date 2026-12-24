<?php

namespace App\Platform\Support\Export;

use Closure;
use Illuminate\Database\Eloquent\Builder;

/**
 * Export mode for a list service. While `run()` is calling a list service's execute(), the service's
 * processListQuery() (ListServiceTrait) does not take one page: it walks every row of the same query (search,
 * filters, scope, sort and its primary-key tie-breaker already applied) in chunks of `$chunk`, gives each chunk to
 * the service's own row enricher, and hands the rows to the sink. One chunk is in memory at a time.
 *
 * The rows are the list's JSON rows exactly as the web receives them (encoded and decoded), so a column reads the
 * same values the screen does.
 */
final class ListExport
{
    /** Rows per chunked query. */
    public static int $chunk = 500;

    private static ?Closure $sink = null;

    /** Run $call (a list service's execute) in export mode; $sink gets each chunk of rows (list<array>). */
    public static function run(Closure $call, Closure $sink): void
    {
        $previous = self::$sink;
        self::$sink = $sink;
        try {
            $call();
        } finally {
            self::$sink = $previous;
        }
    }

    public static function active(): bool
    {
        return self::$sink !== null;
    }

    /**
     * Walk $query (already filtered and sorted) in chunks; $enrich turns a chunk of model arrays into list rows.
     * Called by ListServiceTrait::processListQuery() in export mode.
     */
    public static function each(Builder $query, Closure $enrich): void
    {
        $sink = self::$sink;
        if ($sink === null) {
            return;
        }
        $query->chunk(max(1, self::$chunk), function ($models) use ($enrich, $sink) {
            $rows = $enrich($models->toArray());
            $sink(json_decode(json_encode(array_values($rows)), true) ?? []);
        });
    }
}
