<?php

namespace App\Platform\Support\Export\Tests;

use App\Platform\Support\Export\CsvFile;
use App\Platform\Support\Export\ExportText;
use Carbon\Carbon;
use Tests\TestCase;

/** the server's file reads as the browser's did (exportList csvCell, fmtDT, fmtDay, sinceMonth, toFixed, String()). */
class ExportTextTest extends TestCase
{
    public function test_cells_are_written_as_csv_cell_wrote_them(): void
    {
        $this->assertSame('"Name","Note"', CsvFile::line(['Name', 'Note']));
        $this->assertSame('"Amina ""AJ""","\'=SUM(A1)"', CsvFile::line(['Amina "AJ"', '=SUM(A1)']));
        $this->assertSame('"-3","\'+2 granted","","\'@x"', CsvFile::line([-3, '+2 granted', null, '@x']));
        $this->assertSame('"12.5","1500","-0.5","true"', CsvFile::line([12.5, 1500.0, -0.5, true]));
        $this->assertSame("\"'-5\n\"", CsvFile::cell("-5\n"), 'a number followed by a newline is not a plain number');
        $this->assertSame('"a,b"', CsvFile::cell(['a', 'b']));
    }

    public function test_dates_months_and_numbers_as_the_web_formats_them(): void
    {
        $en = new ExportText('en', 'Africa/Dar_es_Salaam');
        $sw = new ExportText('sw', 'Africa/Dar_es_Salaam');
        $this->assertSame('10 Oct, 10:37', $en->dt('2026-10-10T10:37:00+03:00'));
        $this->assertSame('10 Oct, 10:37', $en->dt('2026-10-10T07:37:00Z'), 'shown in the shop\'s time zone');
        $this->assertSame('5 Sept, 09:05', $en->dt('2026-09-05T09:05:00+03:00'));
        $this->assertSame('5 Mac, 09:05', $sw->dt('2026-03-05T09:05:00+03:00'));
        $this->assertSame('8 Oct 2026', $en->day('2026-10-08'));
        $this->assertSame('8 Okt 2026', $sw->day('2026-10-08T23:30:00+03:00'));
        $this->assertSame('Des 2025', $sw->month('2025-12-18T09:00:00+03:00'));
        $this->assertSame('', $en->month('not a date'));
        $this->assertSame('', $en->dt(null));
        $this->assertSame(['1000.00', '833.3333', '0.00'], [ExportText::fixed(1000), ExportText::fixed('833.33333', 4), ExportText::fixed(-0.001)]);
    }

    public function test_words_plurals_and_file_names(): void
    {
        $en = new ExportText('en', 'Africa/Dar_es_Salaam');

        Carbon::setTestNow(Carbon::parse('2026-10-15 23:30', 'Africa/Dar_es_Salaam'));
        $this->assertSame('Shop Kariakoo - users - 2026-10-15.csv', $en->fileName('users', 'Shop / Kariakoo'));
        $this->assertSame('roles - 2026-10-15.csv', $en->fileName('roles'));
        Carbon::setTestNow();
    }
}
