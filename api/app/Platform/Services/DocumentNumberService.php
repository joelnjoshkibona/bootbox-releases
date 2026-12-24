<?php

namespace App\Platform\Services;

use Illuminate\Support\Facades\DB;

/**
 * Server-generated document numbers: CN-2026-0001, ST-2026-0001, ...
 *
 * One sequence per prefix per calendar year, read from the document's own table under a
 * row lock inside the caller's transaction. The sequence spans the whole table (every
 * organization), as the number column's unique index does, so two organizations never
 * share a number. The last number is the numerically largest: numbers of the same stem
 * differ only in their digits, so the longer one is larger and equal lengths sort as text
 * (ST-2026-10000 follows ST-2026-9999; a text sort alone would put 9999 last and repeat
 * 10000). The padding grows past WIDTH digits instead of truncating. A concurrent insert
 * that still slips through hits the unique index, which every create service already
 * reports as a 422 conflict, so a duplicate can never be stored.
 */
class DocumentNumberService
{
    public const WIDTH = 4;

    public function next(string $prefix, string $table, string $column = 'number', ?int $year = null): string
    {
        $year ??= (int) now()->format('Y');
        $stem = "{$prefix}-{$year}-";

        $last = DB::table($table)
            ->where($column, 'like', $stem.'%')
            ->lockForUpdate()
            ->orderByRaw('LENGTH('.DB::getQueryGrammar()->wrap($column).') DESC')
            ->orderByDesc($column)
            ->value($column);

        $sequence = 0;
        if ($last !== null && preg_match('/(\d+)$/', (string) $last, $matches)) {
            $sequence = (int) $matches[1];
        }

        return $stem.str_pad((string) ($sequence + 1), self::WIDTH, '0', STR_PAD_LEFT);
    }
}
