<?php

namespace App\Support;

/**
 * Invoice arithmetic in whole sen (master prompt sections 13 and 22). Each line is
 * quantity x unit price, rounded half up to the sen; tax is charged per line on that amount;
 * the invoice discount is taken off the subtotal and cannot exceed it.
 * total = subtotal - discount + tax.
 */
class InvoiceTotals
{
    /**
     * @param  list<array{quantity: float|int|string, unit_price_sen: int, tax_rate: float|int|string}>  $lines
     * @return array{lines: list<array{line_total_sen: int, tax_sen: int}>, subtotal_sen: int, discount_sen: int, tax_sen: int, total_sen: int}
     */
    public static function compute(array $lines, int $discountSen = 0): array
    {
        $out = [];
        $subtotal = 0;
        $tax = 0;
        foreach ($lines as $line) {
            // Quantities have two decimals: work in hundredths so no float rounding creeps in.
            $hundredths = (int) round(((float) $line['quantity']) * 100);
            $lineTotal = intdiv($hundredths * $line['unit_price_sen'] + 50, 100);
            $rateHundredths = (int) round(((float) $line['tax_rate']) * 100);
            $lineTax = intdiv($lineTotal * $rateHundredths + 5000, 10000);
            $out[] = ['line_total_sen' => $lineTotal, 'tax_sen' => $lineTax];
            $subtotal += $lineTotal;
            $tax += $lineTax;
        }
        $discount = min(max(0, $discountSen), $subtotal);

        return [
            'lines' => $out,
            'subtotal_sen' => $subtotal,
            'discount_sen' => $discount,
            'tax_sen' => $tax,
            'total_sen' => $subtotal - $discount + $tax,
        ];
    }
}
