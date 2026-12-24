<?php

namespace App\Platform\Support\Export;

/**
 * CSV text as the web's exportList wrote it (csvCell / toCsv): every cell quoted, quotes doubled, a leading
 * =, +, -, @, tab or carriage return (a spreadsheet formula) neutralised with a leading ' unless the cell is a plain
 * number; cells joined with commas, lines with "\n", no byte-order mark and no newline after the last line.
 */
final class CsvFile
{
    public static function cell(mixed $v): string
    {
        $s = ExportText::str($v);
        if (preg_match('/^[=+\-@\t\r]/', $s) && ! preg_match('/^[+-]?\d+(\.\d+)?$/D', $s)) {
            $s = "'".$s;
        }

        return '"'.str_replace('"', '""', $s).'"';
    }

    /** @param  array<int, mixed>  $cells */
    public static function line(array $cells): string
    {
        return implode(',', array_map(fn ($c) => self::cell($c), $cells));
    }
}
