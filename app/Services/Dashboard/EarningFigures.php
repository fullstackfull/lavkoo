<?php

namespace App\Services\Dashboard;

use App\Services\Reports\ReportWindow;
use Closure;

/**
 * What the platform earned, for the dashboard. The figures are the ones of the earning report itself, read by it: the counter and the report a
 * reader opens from it say the same number.
 */
final class EarningFigures
{
    /** What the report adds and takes away to reach its total, in the order it is told, and whether it is taken away. */
    private const PARTS = [
        'total_inhouse_earning' => false,
        'total_commission' => false,
        'total_shipping_earn' => false,
        'total_tax' => false,
        'total_discount_given' => true,
        'total_refund_given' => true,
        'total_deliveryman_incentive' => true,
    ];

    public function __construct(private readonly FiguresInMoney $money)
    {
    }

    /**
     * @param Closure(string, ?string, ?string): list<array{currency_code: ?string, currency_rate: float|null, statistics: array<string, mixed>}> $report
     *        the blocks of the earning report for a type of period and the two days of a custom one
     * @return list<array<string, mixed>>
     */
    public function of(DashboardPeriod $period, Closure $report): array
    {
        $before = $this->comparedWith(period: $period);
        $portions = [
            ...array_map(fn (array $block): array => $this->portion(block: $block, period: $period, isHeldAgainst: $before !== null), $this->read(period: $period, report: $report)),
            ...array_map(static fn (array $block): array => ['counted_in' => $block, 'figures' => ['value' => 0.0, 'before' => self::total(statistics: $block['statistics'])]], $before === null ? [] : $this->read(period: $before, report: $report)),
        ];
        $asked = $period->market === null ? null : $this->money->currencyToExpect(market: $period->market);
        $portions = array_values(array_filter($portions, static fn (array $portion): bool => $asked === null || orderCurrencyCode(order: $portion['counted_in']) === $asked));

        return array_map(fn (array $block): array => [...$block, 'parts' => $this->partsOf(block: $block)], $this->money->blocks(portions: $portions, market: $period->market));
    }

    /** @param array<string, mixed> $block */
    private function portion(array $block, DashboardPeriod $period, bool $isHeldAgainst): array
    {
        $earned = array_values($block['statistics']['total_earning_statistics'] ?? []);
        $places = array_values($period->places());

        return ['counted_in' => $block, 'figures' => [
            'value' => self::total(statistics: $block['statistics']),
            'before' => $isHeldAgainst ? 0.0 : null,
            // The report cuts a period its own way; its line is drawn where the two cut it alike.
            'series' => count($earned) !== count($places) ? [] : array_map(static fn (mixed $amount, ?float $place): ?float => $place === null ? null : (float) $amount, $earned, $places),
            'parts' => array_map(static fn (string $part): float => (float) ($block['statistics'][$part] ?? 0), array_combine(array_keys(self::PARTS), array_keys(self::PARTS))),
        ]];
    }

    /**
     * @param array<string, mixed> $block
     * @return list<array{key: string, label: string, taken_away: bool, value: float, text: string}>
     */
    private function partsOf(array $block): array
    {
        $labels = [
            'total_inhouse_earning' => translate('in-House_Earning'),
            'total_commission' => translate('commission_Earning'),
            'total_shipping_earn' => translate('earn_From_Shipping'),
            'total_tax' => translate('VAT/TAX'),
            'total_discount_given' => translate('discount_Given'),
            'total_refund_given' => translate('refund_Given'),
            'total_deliveryman_incentive' => translate('deliveryman_incentive'),
        ];

        return array_map(
            fn (string $part, bool $isTakenAway): array => [
                'key' => $part,
                'label' => $labels[$part],
                'taken_away' => $isTakenAway,
                'value' => round($block['parts'][$part] ?? 0.0, $block['decimals']),
                'text' => $this->money->written(currencyCode: $block['currency'], amount: $block['parts'][$part] ?? 0.0),
            ],
            array_keys(self::PARTS),
            self::PARTS,
        );
    }

    /** The report counts whole days, so a day that is not over cannot be held against one that is. */
    private function comparedWith(DashboardPeriod $period): ?DashboardPeriod
    {
        $before = $period->type === ReportWindow::TODAY ? null : $period->before();

        return $before === null ? null : new DashboardPeriod(
            type: ReportWindow::CUSTOM,
            window: ReportWindow::make(type: ReportWindow::CUSTOM, from: $before->window->from->toDateString(), to: $before->window->to->toDateString()),
            market: $period->market,
        );
    }

    private function read(DashboardPeriod $period, Closure $report): array
    {
        return $report(
            $period->type === DashboardPeriod::EVERYTHING ? ReportWindow::CUSTOM : $period->type,
            $period->window->from->toDateString(),
            $period->window->to->toDateString(),
        );
    }

    /** @param array<string, mixed> $statistics */
    private static function total(array $statistics): float
    {
        return array_sum(array_map(floatval(...), $statistics['total_earning_statistics'] ?? []));
    }
}
