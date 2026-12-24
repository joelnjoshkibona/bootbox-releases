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
}
