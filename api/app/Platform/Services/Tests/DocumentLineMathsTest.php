<?php

namespace App\Platform\Services\Tests;

use App\Platform\Services\BaseService;
use App\Platform\Support\DocumentLines\LineMaths;
use Tests\TestCase;

/**
 * Documents with lines on the server: a document's money from its lines, prices before VAT (the default) or including VAT (VAT taken out
 * of each line, total × rate / (100 + rate), 2 decimals half away from zero), and a total the user saw
 * that differs from the server's refused with 409 and the server's totals.
 */
class DocumentLineMathsTest extends TestCase
{
    /** The kit's worked priced document: prices with VAT 18% inside. */
    private const LINES_INCL = [
        ['qty' => 4, 'price' => 14750, 'disc' => 0, 'vat' => 18],
        ['qty' => 1, 'price' => 171100, 'disc' => 5, 'vat' => 18],
        ['qty' => 10, 'price' => 5310, 'disc' => 0, 'vat' => 18],
    ];

    public function test_prices_including_vat_take_the_vat_out_of_each_line(): void
    {
        $maths = app(LineMaths::class);

        $toner = $maths->line(self::LINES_INCL[1], true);
        $this->assertEquals(162545.0, $toner['total']);
        $this->assertEquals(24795.0, $toner['tax']);
        $this->assertEquals(137750.0, $toner['net']);
        $this->assertEquals(8555.0, $toner['disc']);
        $this->assertEquals(145000.0, $toner['unit_net']);

        $t = $maths->totals(self::LINES_INCL, true);
        $this->assertEquals([232750.0, 41895.0, 274645.0], [$t['net'], $t['tax'], $t['total']]);
        $this->assertEquals($t['total'], $t['net'] + $t['tax'], 'excl. + VAT is always the total');
    }

    public function test_each_figure_rounds_to_two_decimals_half_away_from_zero(): void
    {
        $maths = app(LineMaths::class);
        // 1 × 10.05 at 18%: VAT 1.533… → 1.53; net 8.52
        $this->assertEquals(['net' => 8.52, 'tax' => 1.53, 'total' => 10.05], array_intersect_key($maths->line(['qty' => 1, 'price' => 10.05, 'vat' => 18], true), ['net' => 0, 'tax' => 0, 'total' => 0]));
        $this->assertEquals(0.03, $maths->round(0.025));
        $this->assertEquals(-0.03, $maths->round(-0.025));
        // a line with no rate takes the default; a 0% line has no VAT inside
        $this->assertEquals(18.0, $maths->line(['qty' => 1, 'price' => 118], true)['tax']);
        $this->assertEquals(0.0, $maths->line(['qty' => 1, 'price' => 118, 'vat' => 0], true)['tax']);
    }

    public function test_the_default_adds_vat_on_top_as_before(): void
    {
        $t = app(LineMaths::class)->totals([['qty' => 4, 'price' => 12500, 'vat' => 18], ['qty' => 1, 'price' => 145000, 'disc' => 5, 'vat' => 18]]);

        $this->assertEquals([187750.0, 33795.0, 221545.0], [$t['net'], $t['tax'], $t['total']]);
    }

    public function test_vat_beside_the_amount_rounds_per_line_so_the_columns_add_up(): void
    {
        $lines = array_fill(0, 3, ['qty' => 1, 'price' => 33.35, 'disc' => 5, 'vat' => 18]); // 31.6825 → 31.68, VAT 5.7024 → 5.70
        $maths = app(LineMaths::class);
        $line = $maths->line($lines[0], mode: LineMaths::BESIDE);
        $t = $maths->totals($lines, mode: LineMaths::BESIDE);

        $this->assertEquals([31.68, 5.70, 37.38], [$line['net'], $line['tax'], $line['total']]);
        $this->assertEquals([95.04, 17.10, 112.14], [$t['net'], $t['tax'], $t['total']]);
        $this->assertEquals([95.05, 17.11, 112.16], array_values(array_intersect_key($maths->totals($lines), ['net' => 0, 'tax' => 0, 'total' => 0])), 'the default still rounds only the totals');
    }

    public function test_a_business_without_vat_has_none_on_any_line_whatever_the_line_says(): void
    {
        foreach ([false, true] as $inclusive) {
            $t = app(LineMaths::class)->totals([['qty' => 2, 'price' => 100, 'vat' => 18], ['qty' => 1, 'price' => 50]], $inclusive, mode: LineMaths::NONE);
            $this->assertEquals([250.0, 0.0, 250.0], [$t['net'], $t['tax'], $t['total']]);
        }
    }

    public function test_a_total_that_differs_from_the_servers_is_refused_with_409_and_the_servers_totals(): void
    {
        $service = app(ProbeLineTotalsService::class);

        $ok = $service->execute(['lines' => self::LINES_INCL, 'total' => 274645]);
        $this->assertSame(200, $ok['code']);
        $this->assertEquals(274645.0, $ok['data']['total']);

        $stale = $service->execute(['lines' => self::LINES_INCL, 'total' => 274646]);
        $this->assertSame(409, $stale['code']);
        $this->assertEquals(41895.0, $stale['data']['totals']['tax']);

        $this->assertSame(200, $service->execute(['lines' => self::LINES_INCL])['code'], 'no claimed total, nothing to compare');
    }
}

final class ProbeLineTotalsService extends BaseService
{
    protected function rules(array $data, array $params): array
    {
        return ['lines' => ['required', 'array'], 'lines.*.qty' => ['required', 'numeric'], 'lines.*.price' => ['required', 'numeric'], 'lines.*.disc' => ['nullable', 'numeric'], 'lines.*.vat' => ['nullable', 'numeric'], 'total' => ['nullable', 'numeric']];
    }

    protected function process(array $valid, array $params): array
    {
        $totals = $this->lineTotals($valid['lines'], true, $valid['total'] ?? null);

        return ['status' => true, 'code' => 200, 'message' => 'ok', 'data' => $totals];
    }
}
