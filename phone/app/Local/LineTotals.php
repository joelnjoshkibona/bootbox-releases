<?php

namespace App\Local;

/**
 * a document's totals worked out on the phone from its lines, the same maths as the server's LineMaths (a
 * line before VAT: quantity × price less its discount %, plus VAT % on it; prices including VAT: the total, VAT taken out
 * of it; a line without a rate takes 18; each total rounded half away from zero). A document's phone module calls it as
 * it saves (LocalModule::saving); after a sync the server's totals are the record's.
 */
final class LineTotals
{
    public const DEFAULT_VAT = 18;

    public static function apply(array $record, bool $pricesIncludeVat = false): array
    {
        if (! isset($record['lines']) || ! is_array($record['lines'])) {
            return $record;
        }
        $net = $tax = $total = 0.0;
        foreach ($record['lines'] as $line) {
            $qty = (float) ($line['qty'] ?? 0);
            $price = (float) ($line['price'] ?? 0);
            $disc = (float) ($line['disc'] ?? 0);
            $rate = ($line['vat'] ?? null) === null || ($line['vat'] ?? '') === '' ? (float) self::DEFAULT_VAT : (float) $line['vat'];
            $gross = $qty * $price;
            if ($pricesIncludeVat) {
                $t = self::round($gross * (1 - $disc / 100));
                $x = self::round($t * $rate / (100 + $rate));
                [$net, $tax, $total] = [$net + $t - $x, $tax + $x, $total + $t];
            } else {
                $n = $gross * (1 - $disc / 100);
                [$net, $tax, $total] = [$net + $n, $tax + $n * $rate / 100, $total + $n * (1 + $rate / 100)];
            }
        }

        return array_merge($record, ['subtotal' => self::round($net), 'tax' => self::round($tax), 'total' => self::round($total)]);
    }

    public static function round(float $value): float
    {
        return round($value + ($value <=> 0) * 1e-9, 2, PHP_ROUND_HALF_UP);
    }
}
