<?php

namespace Tests\Feature\Local;

use App\Local\LineTotals;
use Tests\TestCase;

/** a document's totals on the phone, the same figures the server's LineMaths gives. */
class LineTotalsTest extends TestCase
{
    public function test_prices_before_vat_and_prices_including_vat(): void
    {
        $lines = [['qty' => 2, 'price' => 1000, 'disc' => 10, 'vat' => 18], ['qty' => 1, 'price' => 250, 'vat' => null]];
        $this->assertSame(['subtotal' => 2050.0, 'tax' => 369.0, 'total' => 2419.0], array_intersect_key(LineTotals::apply(['lines' => $lines]), array_flip(['subtotal', 'tax', 'total'])));
        $inc = LineTotals::apply(['lines' => [['qty' => 3, 'price' => 118]]], true);
        $this->assertSame([300.0, 54.0, 354.0], [$inc['subtotal'], $inc['tax'], $inc['total']]);
        $this->assertSame(['name' => 'No lines'], LineTotals::apply(['name' => 'No lines']));
    }

    /** The server's LineMaths gives these for the same lines (prices before VAT: 26.76, 4.82, 31.57). */
    private const LINES = [['qty' => 1, 'price' => 10.03, 'vat' => 18], ['qty' => 1, 'price' => 10.03, 'vat' => 18], ['qty' => 3, 'price' => 2.35, 'disc' => 5, 'vat' => null]];

    public function test_a_quote_with_vat_beside_the_amount_saved_on_the_phone_has_the_servers_totals(): void
    {
        $saved = LineTotals::apply(['customer' => 'Amina', 'lines' => self::LINES], false, LineTotals::BESIDE);

        // each line's amount and its VAT rounded first (10.03 + 1.81, twice; 6.70 + 1.21), so the VAT column adds up
        $this->assertSame([26.76, 4.83, 31.59], [$saved['subtotal'], $saved['tax'], $saved['total']]);
        $this->assertSame(self::LINES, $saved['lines'], 'the lines are kept as they came');
    }

    public function test_a_document_from_a_business_without_vat_has_no_vat_and_its_lines_are_kept_at_vat_0(): void
    {
        foreach ([false, true] as $inc) {
            $saved = LineTotals::apply(['customer' => 'Omari', 'lines' => self::LINES], $inc, LineTotals::NONE);

            $this->assertSame([26.76, 0.0, 26.76], [$saved['subtotal'], $saved['tax'], $saved['total']], $inc ? 'prices including VAT' : 'prices before VAT');
            $this->assertSame([0, 0, 0], array_column($saved['lines'], 'vat'), 'the lines agree with the totals, as the server saves them');
        }
    }
}
