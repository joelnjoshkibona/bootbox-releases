<?php

namespace App\Local;

/**
 * a document's totals worked out on the phone from its lines, the same maths as the server's LineMaths (a
 * line before VAT: quantity × price less its discount %, plus VAT % on it; prices including VAT: the total, VAT taken out
 * of it; a line without a rate takes 18; each total rounded half away from zero). VAT beside the amount (BESIDE, prices
 * before VAT only) rounds each line's amount and its VAT; a business that charges no VAT (NONE) has none on any line, and
 * its lines are kept with VAT 0, as the server saves them. A document's phone module calls it as it saves
 * (LocalModule::saving), with the same VAT its model's lineVat() gives; after a sync the server's totals are the record's.
 */
final class LineTotals
{
    public const DEFAULT_VAT = 18;

    /** Each line shows its amount before VAT and its own VAT beside it. */
    public const BESIDE = 'beside';

    /** The business charges no VAT. */
    public const NONE = 'none';

    /** @param  string  $vat  how VAT shows: '' (as the prices say), BESIDE or NONE */
    public static function apply(array $record, bool $pricesIncludeVat = false, string $vat = ''): array
    {
        if (! isset($record['lines']) || ! is_array($record['lines'])) {
            return $record;
        }
        if ($vat === self::NONE) {
            $record['lines'] = array_map(fn ($line) => is_array($line) ? array_merge($line, ['vat' => 0]) : $line, $record['lines']);
        }
        $net = $tax = $total = 0.0;
        foreach ($record['lines'] as $line) {
            $qty = (float) ($line['qty'] ?? 0);
            $price = (float) ($line['price'] ?? 0);
            $disc = (float) ($line['disc'] ?? 0);
            $rate = ($line['vat'] ?? null) === null || ($line['vat'] ?? '') === '' ? (float) self::DEFAULT_VAT : (float) $line['vat'];
            $gross = $qty * $price;
            if ($pricesIncludeVat && $vat !== self::NONE) {
                $t = self::round($gross * (1 - $disc / 100));
                $x = self::round($t * $rate / (100 + $rate));
                [$net, $tax, $total] = [$net + $t - $x, $tax + $x, $total + $t];
            } elseif ($vat === self::BESIDE) {
                $n = self::round($gross * (1 - $disc / 100));
                $x = self::round($n * $rate / 100);
                [$net, $tax, $total] = [$net + $n, $tax + $x, $total + self::round($n + $x)];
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
