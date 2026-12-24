<?php

namespace App\Platform\Reports;

use DateTimeInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Rows worked out in code (Report::rows()) as a query the report viewer can wrap like any source. Each row is a
 * `select ? as …` of bound values; they are joined by UNION ALL in nested chunks, so no compound select grows past
 * SQLite's limit of 500 terms. Number and money columns are cast so they sort and total as numbers; dates are bound
 * as `Y-m-d H:i:s`; no rows is an empty select of the same columns.
 */
final class LiteralRows
{
    private const CHUNK = 100;

    /** @param array<string, string> $columns key => kind (a field type, or 'key' for the row key)  @param iterable<array<string, mixed>> $rows */
    public static function query(array $columns, iterable $rows): Builder
    {
        $grammar = DB::query()->getGrammar();
        $select = implode(', ', array_map(fn ($key, $kind) => (in_array($kind, ['number', 'money'], true) ? 'CAST(? AS DECIMAL(18, 2))' : '?').' as '.$grammar->wrap($key), array_keys($columns), $columns));
        $bind = fn (array $row) => array_map(function ($key) use ($row) {
            $v = $row[$key] ?? null;

            return $v instanceof DateTimeInterface ? $v->format('Y-m-d H:i:s') : (is_bool($v) ? (int) $v : $v);
        }, array_keys($columns));

        $parts = [];
        foreach ($rows as $row) {
            $parts[] = DB::query()->selectRaw($select, $bind((array) $row));
        }
        if ($parts === []) {
            return DB::query()->selectRaw($select, array_fill(0, count($columns), null))->limit(0);
        }
        $n = 0;
        while (count($parts) > 1) {
            $parts = array_map(function ($chunk) use (&$n) {
                $first = array_shift($chunk);
                foreach ($chunk as $q) {
                    $first->unionAll($q);
                }

                return DB::query()->fromSub($first, 'r'.$n++)->select('*');
            }, array_chunk($parts, self::CHUNK));
        }

        return $parts[0];
    }
}
