<?php

namespace App\Support;

/**
 * Project costing (master prompt section 15). Costs are whole sen.
 *
 * Lines are grouped by section (labour, services, software, equipment, travel, training,
 * miscellaneous). Each line costs quantity x unit cost. Contingency is a percentage of the
 * direct cost. The recommended price gives the target gross margin on the total cost:
 * price = cost / (1 - margin). Break-even is the total cost. When a quoted price is given,
 * gross profit and margin are computed from it.
 */
class Costing
{
    public const SECTIONS = ['labour', 'services', 'software', 'equipment', 'travel', 'training', 'misc'];

    /**
     * @param  list<array{section: string, description?: string, quantity: float|int|string, unit_cost_sen: int}>  $lines
     * @return array{by_section: array<string, int>, direct_cost_sen: int, contingency_sen: int, total_cost_sen: int, break_even_sen: int, recommended_price_sen: int, gross_profit_sen: int|null, margin_pct: float|null}
     */
    public static function compute(array $lines, float $contingencyPct, float $targetMarginPct, ?int $quotedPriceSen = null): array
    {
        $bySection = array_fill_keys(self::SECTIONS, 0);
        foreach ($lines as $line) {
            $hundredths = (int) round(((float) $line['quantity']) * 100);
            $bySection[$line['section']] += intdiv($hundredths * (int) $line['unit_cost_sen'] + 50, 100);
        }
        $direct = array_sum($bySection);
        $contingency = intdiv($direct * (int) round($contingencyPct * 100) + 5000, 10000);
        $total = $direct + $contingency;
        $margin = min(max($targetMarginPct, 0), 95);
        $recommended = (int) ceil($total / (1 - $margin / 100));

        $profit = $quotedPriceSen === null ? null : $quotedPriceSen - $total;
        $marginPct = $quotedPriceSen ? round($profit / $quotedPriceSen * 100, 1) : null;

        return [
            'by_section' => $bySection,
            'direct_cost_sen' => $direct,
            'contingency_sen' => $contingency,
            'total_cost_sen' => $total,
            'break_even_sen' => $total,
            'recommended_price_sen' => $recommended,
            'gross_profit_sen' => $profit,
            'margin_pct' => $marginPct,
        ];
    }
}
