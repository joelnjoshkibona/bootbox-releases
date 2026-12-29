<?php

namespace App\Platform\Support\DocumentLines;

use Illuminate\Database\Eloquent\Model;

/**
 * the money of a document's lines, worked out on the server with the same rules as the web's DocLines, so the
 * server's numbers win (a difference is a 409).
 *
 * Prices before VAT (the default): a line is quantity × price less its discount %, and VAT % is added on the net.
 * Prices including VAT: the line total is quantity × price less its discount, to 2 decimals; VAT is
 * taken out of it, total × rate / (100 + rate), to 2 decimals; the net is total − VAT, so net + VAT is always the total.
 * VAT beside the amount (BESIDE, prices before VAT only): the amount and its VAT are each rounded per line, so a list
 * that shows both adds up to the totals. A business that charges no VAT (NONE): no VAT on any line, whatever it says.
 * A discount is a percent, or an amount of money when the document's LINES say 'discount' => 'amount': its share of the
 * line, amount / (quantity × price), is taken off, never more than all of it.
 * Rounding is to 2 decimals, half away from zero. A line without a VAT rate takes the default rate.
 */
class LineMaths
{
    public const DEFAULT_VAT = 18;

    /** Each line shows its amount before VAT and its own VAT beside it. */
    public const BESIDE = 'beside';

    /** The business charges no VAT. */
    public const NONE = 'none';

    /** @var array{qty: string, price: string, disc: string, vat: string} */
    private const FIELDS = ['qty' => 'qty', 'price' => 'price', 'disc' => 'disc', 'vat' => 'vat'];

    public function round(float $value): float
    {
        return round($value + ($value <=> 0) * 1e-9, 2, PHP_ROUND_HALF_UP); // half away from zero, as the web
    }

    /**
     * @param  array<string, mixed>  $line  with `disc_amount` => true its discount is an amount of money
     * @param  array<string, string>  $fields  the line's column for qty, price, disc and vat, when they are named otherwise
     * @param  string  $mode  how VAT shows: '' (as the prices say), BESIDE or NONE
     * @return array{qty: float, price: float, unit_net: float, disc: float, net: float, tax: float, total: float}
     */
    public function line(array $line, bool $pricesIncludeVat = false, array $fields = [], string $mode = ''): array
    {
        $f = $fields + self::FIELDS;
        $qty = (float) ($line[$f['qty']] ?? 0);
        $price = (float) ($line[$f['price']] ?? 0);
        $rawVat = $line[$f['vat']] ?? null;
        $vat = match (true) {
            $mode === self::NONE => 0.0,
            $rawVat === null || $rawVat === '' => (float) self::DEFAULT_VAT,
            default => (float) $rawVat,
        };
        $gross = $qty * $price;
        $disc = (float) ($line[$f['disc']] ?? 0);
        $share = match (true) {
            ! ($line['disc_amount'] ?? false) => $disc / 100,
            $gross > 0 => min(1, $disc / $gross),
            default => 0,
        };

        if ($pricesIncludeVat && $mode !== self::NONE) {
            $total = $this->round($gross * (1 - $share));
            $tax = $this->round($total * $vat / (100 + $vat));

            return ['qty' => $qty, 'price' => $price, 'unit_net' => $this->round($price * 100 / (100 + $vat)), 'disc' => $this->round($gross - $total), 'net' => $this->round($total - $tax), 'tax' => $tax, 'total' => $total];
        }

        if ($mode === self::BESIDE) {
            $net = $this->round($gross * (1 - $share));
            $tax = $this->round($net * $vat / 100);

            return ['qty' => $qty, 'price' => $price, 'unit_net' => $price, 'disc' => $this->round($gross - $net), 'net' => $net, 'tax' => $tax, 'total' => $this->round($net + $tax)];
        }

        $net = $gross * (1 - $share);
        $tax = $net * $vat / 100;

        return ['qty' => $qty, 'price' => $price, 'unit_net' => $price, 'disc' => $gross - $net, 'net' => $net, 'tax' => $tax, 'total' => $net + $tax];
    }

    /**
     * The document's totals, each the sum of its lines' figures.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @param  array<string, string>  $fields
     * @return array{lines: int, qty: float, disc: float, net: float, tax: float, total: float}
     */
    public function totals(array $lines, bool $pricesIncludeVat = false, array $fields = [], string $mode = ''): array
    {
        $t = ['lines' => 0, 'qty' => 0.0, 'disc' => 0.0, 'net' => 0.0, 'tax' => 0.0, 'total' => 0.0];
        foreach ($lines as $line) {
            $c = $this->line($line, $pricesIncludeVat, $fields, $mode);
            $t['lines']++;
            foreach (['qty', 'disc', 'net', 'tax', 'total'] as $k) {
                $t[$k] += $c[$k];
            }
        }
        foreach (['disc', 'net', 'tax', 'total'] as $k) {
            $t[$k] = $this->round($t[$k]);
        }

        return $t;
    }

    /** How VAT shows on the document once $header is saved on it (its business may be changing in this very save). */
    public function vatOf(Model $document, array $header = []): string
    {
        return method_exists($document, 'lineVat') ? (clone $document)->unsetRelations()->forceFill($header)->lineVat() : (string) ($document::LINES['vat'] ?? '');
    }
}
